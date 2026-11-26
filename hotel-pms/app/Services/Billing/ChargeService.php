<?php

namespace App\Services\Billing;

use App\Enums\BookingStatus;
use App\Enums\FolioLineType;
use App\Enums\Permission;
use App\Enums\TaxCalculation;
use App\Models\Booking;
use App\Models\Extra;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\User;
use App\Services\Bookings\BookingInventory;
use App\Services\Pricing\ExtraCalculator;
use App\Services\Pricing\TaxCalculator;
use App\Services\Pricing\TaxRule;
use App\Services\Pricing\TaxRules;
use App\Support\Activity\ActivityLogger;
use App\Support\Hotel\CurrentHotel;
use App\Support\Money\Money;
use Illuminate\Validation\ValidationException;

/**
 * Charges posted to a bill (FR-7.2, FR-7.10, FR-7.9), each with the taxes it is charged with:
 *
 * - extras at their set price for the stay (per stay, night, person or person-night) or an
 *   edited price, taxed with the taxes for extras;
 * - discounts by percentage or amount of the bill's charges, with a reason; staff without
 *   discounts.give_above_limit may discount a bill by at most the hotel's limit in total. A
 *   discount lowers the percentage taxes of rooms with it; fixed levies stay as they are;
 * - corrections: a posted line is cancelled by a reversing line with a reason, and moving a line
 *   to another bill is a correction plus the same line on that bill.
 *
 * Every change runs with the booking locked, is logged and updates the payment status.
 */
final class ChargeService
{
    public function __construct(
        private readonly BookingInventory $bookings,
        private readonly FolioStatements $statements,
        private readonly PaymentStatusSync $status,
        private readonly ExtraCalculator $extras,
        private readonly TaxCalculator $taxes,
        private readonly TaxRules $taxRules,
        private readonly ActivityLogger $activity,
        private readonly CurrentHotel $currentHotel,
    ) {}

    /**
     * @param  string|null  $unitPrice  an edited price per unit; null = the extra's price for the stay
     */
    public function postExtra(Folio $folio, Extra $extra, int $quantity, ?string $unitPrice, string $date, User $actor): FolioLine
    {
        return $this->bookings->locked($folio->booking, function (Booking $booking) use ($folio, $extra, $quantity, $unitPrice, $date, $actor): FolioLine {
            $this->ensureBillable($booking);
            $currency = $booking->currency;
            $persons = $booking->adults + $booking->children;
            $unit = $unitPrice !== null ? Money::of($unitPrice, $currency) : $this->extras->charge($extra, $booking->nightsCount(), $persons, $currency);
            $amount = $unit->multipliedBy($quantity);
            $taxes = $this->taxes->forLine($amount, $this->taxRules->forExtras(), $persons);

            $line = $this->write($booking, $folio, [
                'type' => FolioLineType::Extra,
                'extra_id' => $extra->id,
                'service_date' => $date,
                'description' => $extra->name,
                'quantity' => $quantity,
                'unit_price' => $unit->toDecimal(),
                'amount' => $amount->toDecimal(),
                'tax_included' => $taxes->includedTotal()->toDecimal(),
                'tax_added' => $taxes->addedTotal()->toDecimal(),
                'taxes' => $taxes->toArray()['lines'],
            ], $actor);

            $this->activity->log('folio.extra_posted', $booking, properties: [
                'bill' => $folio->position,
                'extra' => $extra->name,
                'quantity' => $quantity,
                'amount' => $amount->toDecimal(),
                'price_edited' => $unitPrice !== null,
            ], actor: $actor);

            return $line;
        });
    }

    /**
     * @param  'percent'|'amount'  $mode
     */
    public function giveDiscount(Folio $folio, string $mode, string $value, string $reason, string $date, User $actor): FolioLine
    {
        return $this->bookings->locked($folio->booking, function (Booking $booking) use ($folio, $mode, $value, $reason, $date, $actor): FolioLine {
            $this->ensureBillable($booking);
            $currency = $booking->currency;
            $statement = $this->statements->forFolio($folio);
            $base = $statement->discountBase();
            $discount = $mode === 'percent' ? $base->percent($value) : Money::of($value, $currency);

            if (! $discount->isPositive()) {
                throw ValidationException::withMessages(['value' => __('billing.errors.discount_zero')]);
            }

            $given = $statement->discountsGiven()->plus($discount);

            if ($given->compareTo($base) > 0) {
                throw ValidationException::withMessages(['value' => __('billing.errors.discount_too_big', ['amount' => $base->minus($statement->discountsGiven())->format($this->locale())])]);
            }

            if (! $actor->can(Permission::GiveDiscountsAboveLimit)) {
                $limitPercent = (string) $this->currentHotel->hotel()->discount_limit_percent;
                $limit = $base->percent($limitPercent);

                if ($given->compareTo($limit) > 0) {
                    throw ValidationException::withMessages(['value' => __('billing.errors.discount_limit', ['percent' => self::plain($limitPercent), 'amount' => $limit->format($this->locale())])]);
                }
            }

            $negative = Money::zero($currency)->minus($discount);
            $percentTaxes = array_values(array_filter($this->taxRules->forRooms(), fn (TaxRule $rule): bool => $rule->calculation === TaxCalculation::Percent));
            $taxes = $this->taxes->forLine($negative, $percentTaxes, 1);

            $line = $this->write($booking, $folio, [
                'type' => FolioLineType::Discount,
                'service_date' => $date,
                'description' => $mode === 'percent' ? __('billing.lines.discount_percent', ['percent' => self::plain($value)]) : __('billing.lines.discount'),
                'quantity' => 1,
                'unit_price' => $negative->toDecimal(),
                'amount' => $negative->toDecimal(),
                'tax_included' => $taxes->includedTotal()->toDecimal(),
                'tax_added' => $taxes->addedTotal()->toDecimal(),
                'taxes' => $taxes->toArray()['lines'],
                'discount_percent' => $mode === 'percent' ? $value : null,
                'reason' => $reason,
            ], $actor);

            $this->activity->log('folio.discount_given', $booking, properties: [
                'bill' => $folio->position,
                'amount' => $discount->toDecimal(),
                'percent' => $mode === 'percent' ? $value : null,
                'reason' => $reason,
            ], actor: $actor);

            return $line;
        });
    }

    /**
     * Cancel a posted extra or discount with a reversing line.
     */
    public function reverse(FolioLine $line, string $reason, User $actor): FolioLine
    {
        return $this->bookings->locked($line->booking, function (Booking $booking) use ($line, $reason, $actor): FolioLine {
            $line = $this->reversible($line);
            $reversal = $this->write($booking, $line->folio, $this->negated($line, $reason), $actor);

            $this->activity->log('folio.line_reversed', $booking, properties: [
                'bill' => $line->folio->position,
                'line' => $line->description,
                'amount' => (string) $line->amount,
                'reason' => $reason,
            ], actor: $actor);

            return $reversal;
        });
    }

    /**
     * Move a posted extra or discount to another bill of the booking (FR-7.12).
     */
    public function move(FolioLine $line, Folio $target, User $actor): FolioLine
    {
        return $this->bookings->locked($line->booking, function (Booking $booking) use ($line, $target, $actor): FolioLine {
            $line = $this->reversible($line);

            if ($target->booking_id !== $booking->id || $target->id === $line->folio_id) {
                throw BillingRefused::because('move_target');
            }

            $this->write($booking, $line->folio, $this->negated($line, __('billing.lines.moved_to', ['bill' => $target->position])), $actor);
            $moved = $this->write($booking, $target, [
                ...$line->only(['type', 'extra_id', 'description', 'quantity', 'unit_price', 'amount', 'tax_included', 'tax_added', 'taxes', 'discount_percent', 'reason']),
                'service_date' => $line->service_date->toDateString(),
            ], $actor);

            $this->activity->log('folio.line_moved', $booking, properties: [
                'line' => $line->description,
                'amount' => (string) $line->amount,
                'from' => $line->folio->position,
                'to' => $target->position,
            ], actor: $actor);

            return $moved;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function write(Booking $booking, Folio $folio, array $attributes, User $actor): FolioLine
    {
        $line = new FolioLine;
        $line->forceFill([
            ...$attributes,
            'booking_id' => $booking->id,
            'folio_id' => $folio->id,
            'currency' => $booking->currency,
            'created_by' => $actor->id,
        ])->save();

        $this->status->sync($booking);

        return $line;
    }

    /**
     * @return array<string, mixed>
     */
    private function negated(FolioLine $line, string $reason): array
    {
        $negate = fn (mixed $amount): string => Money::zero($line->currency)->minus(Money::of((string) $amount, $line->currency))->toDecimal();

        return [
            'type' => $line->type,
            'extra_id' => $line->extra_id,
            'reverses_id' => $line->id,
            'service_date' => $line->service_date->toDateString(),
            'description' => $line->description,
            'quantity' => $line->quantity,
            'unit_price' => $negate($line->unit_price),
            'amount' => $negate($line->amount),
            'tax_included' => $negate($line->tax_included),
            'tax_added' => $negate($line->tax_added),
            'taxes' => array_map(fn (array $tax): array => [...$tax, 'amount' => $negate($tax['amount'])], $line->taxes ?? []),
            'discount_percent' => $line->discount_percent,
            'reason' => $reason,
        ];
    }

    /**
     * The line read fresh, if it can still be corrected: not a correction, not corrected yet.
     */
    private function reversible(FolioLine $line): FolioLine
    {
        $line = FolioLine::query()->with('folio')->findOrFail($line->id);

        if ($line->reverses_id !== null || FolioLine::query()->where('reverses_id', $line->id)->exists()) {
            throw BillingRefused::because('line_reversed');
        }

        return $line;
    }

    /**
     * Charges go on bills of bookings that are or were staying (not cancelled or no-show).
     */
    private function ensureBillable(Booking $booking): void
    {
        if (in_array($booking->status, [BookingStatus::Cancelled, BookingStatus::NoShow], true)) {
            throw BillingRefused::because('not_billable', ['status' => $booking->status->label()]);
        }
    }

    private function locale(): string
    {
        return $this->currentHotel->hotel()->locale;
    }

    /**
     * "10.00" → "10", "12.50" → "12.5", "10" → "10".
     */
    private static function plain(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }
}
