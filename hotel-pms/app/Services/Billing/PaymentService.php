<?php

namespace App\Services\Billing;

use App\Enums\BookingStatus;
use App\Enums\PaymentKind;
use App\Models\Booking;
use App\Models\Folio;
use App\Models\Hotel;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\Bookings\BookingInventory;
use App\Support\Activity\ActivityLogger;
use App\Support\Hotel\CurrentHotel;
use App\Support\Hotel\HotelClock;
use App\Support\Money\Money;
use Illuminate\Validation\ValidationException;

/**
 * The payment ledger (FR-7.3, FR-7.4, FR-7.9, FR-7.11, FR-7.13). Rows are only ever added:
 *
 * - record: money received on a bill, in the main or the second currency (converted at the
 *   hotel's rate of the moment, which the row keeps); a payment before check-in is a deposit;
 * - refund: money given back against a payment, at most what is left of it, in its currency and
 *   at its rate;
 * - reverse: cancel a payment or refund that was entered by mistake (a payment's refunds are
 *   reversed first).
 *
 * Payments and refunds get a gapless receipt number. Every change runs with the booking locked,
 * is logged and updates the payment status.
 */
final class PaymentService
{
    public function __construct(
        private readonly BookingInventory $bookings,
        private readonly DocumentNumbering $numbering,
        private readonly PaymentStatusSync $status,
        private readonly ActivityLogger $activity,
        private readonly CurrentHotel $currentHotel,
        private readonly HotelClock $clock,
    ) {}

    /**
     * @param  array{payment_method_id: int|string, amount: string, currency?: string|null, reference?: string|null, is_vcc?: bool}  $data
     * @param  bool|null  $deposit  null = a deposit when the guest has not checked in yet
     */
    public function record(Folio $folio, array $data, User $actor, ?bool $deposit = null): Payment
    {
        return $this->bookings->locked($folio->booking, function (Booking $booking) use ($folio, $data, $actor, $deposit): Payment {
            $hotel = $this->currentHotel->hotel();
            $method = PaymentMethod::query()->where('is_active', true)->findOrFail((int) $data['payment_method_id']);
            [$currency, $rate] = $this->rateFor($hotel, $data['currency'] ?? null);
            $amount = Money::of($data['amount'], $currency);

            if (! $amount->isPositive()) {
                throw ValidationException::withMessages(['amount' => __('billing.errors.amount_positive')]);
            }

            $payment = $this->write($booking, $folio, [
                'kind' => PaymentKind::Payment,
                'payment_method_id' => $method->id,
                'method_name' => $method->name,
                'method_type' => $method->type,
                'currency' => $currency,
                'amount' => $amount->toDecimal(),
                'exchange_rate' => $rate,
                'hotel_amount' => $this->inMainCurrency($amount, $rate, $hotel->currency)->toDecimal(),
                'reference' => $data['reference'] ?? null,
                'is_deposit' => $deposit ?? $booking->status === BookingStatus::Confirmed,
                'is_vcc' => (bool) ($data['is_vcc'] ?? false),
                'receipt_number' => $this->numbering->next(DocumentNumbering::RECEIPT),
            ], $actor);

            $this->activity->log('payment.recorded', $booking, properties: $this->describe($payment, $folio), actor: $actor);

            return $payment;
        });
    }

    public function refund(Payment $payment, string $amount, string $reason, User $actor): Payment
    {
        return $this->bookings->locked($payment->booking, function (Booking $booking) use ($payment, $amount, $reason, $actor): Payment {
            $payment = Payment::query()->with('folio')->findOrFail($payment->id);

            if ($payment->kind !== PaymentKind::Payment) {
                throw BillingRefused::because('refund_payments_only');
            }

            $this->ensureNotReversed($payment);
            $refund = Money::of($amount, $payment->currency);
            $refundable = $this->refundable($payment);

            if (! $refund->isPositive()) {
                throw ValidationException::withMessages(['amount' => __('billing.errors.amount_positive')]);
            }

            if ($refund->compareTo($refundable) > 0) {
                throw ValidationException::withMessages(['amount' => __('billing.errors.refund_too_much', ['amount' => $refundable->format($this->currentHotel->hotel()->locale)])]);
            }

            $negative = Money::zero($payment->currency)->minus($refund);
            $row = $this->write($booking, $payment->folio, [
                ...$this->copied($payment),
                'kind' => PaymentKind::Refund,
                'amount' => $negative->toDecimal(),
                'hotel_amount' => $this->inMainCurrency($negative, (string) $payment->exchange_rate, $booking->currency)->toDecimal(),
                'reason' => $reason,
                'receipt_number' => $this->numbering->next(DocumentNumbering::RECEIPT),
            ], $actor);

            $this->activity->log('payment.refunded', $booking, properties: [...$this->describe($row, $payment->folio), 'payment' => $payment->receipt_number, 'reason' => $reason], actor: $actor);

            return $row;
        });
    }

    public function reverse(Payment $payment, string $reason, User $actor): Payment
    {
        return $this->bookings->locked($payment->booking, function (Booking $booking) use ($payment, $reason, $actor): Payment {
            $payment = Payment::query()->with('folio')->findOrFail($payment->id);

            if ($payment->kind === PaymentKind::Reversal) {
                throw BillingRefused::because('reverse_reversal');
            }

            $this->ensureNotReversed($payment);

            if ($payment->kind === PaymentKind::Payment && ! $this->refundable($payment)->equals(Money::of($payment->amount, $payment->currency))) {
                throw BillingRefused::because('reverse_refunds_first');
            }

            $negate = fn (mixed $value, string $currency): string => Money::zero($currency)->minus(Money::of((string) $value, $currency))->toDecimal();
            $row = $this->write($booking, $payment->folio, [
                ...$this->copied($payment),
                'kind' => PaymentKind::Reversal,
                'amount' => $negate($payment->amount, $payment->currency),
                'hotel_amount' => $negate($payment->hotel_amount, $booking->currency),
                'reason' => $reason,
                'receipt_number' => null,
            ], $actor);

            $this->activity->log('payment.reversed', $booking, properties: [...$this->describe($row, $payment->folio), 'payment' => $payment->receipt_number, 'reason' => $reason], actor: $actor);

            return $row;
        });
    }

    /**
     * What can still be refunded of a payment, in its currency: its amount less refunds that
     * were not reversed.
     */
    public function refundable(Payment $payment): Money
    {
        $refunds = Payment::query()->where('parent_id', $payment->id)->where('kind', PaymentKind::Refund->value)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('payments AS r')->whereColumn('r.parent_id', 'payments.id')->where('r.kind', PaymentKind::Reversal->value))
            ->pluck('amount')
            ->map(fn ($value): Money => Money::of((string) $value, $payment->currency))
            ->all();

        return Money::of($payment->amount, $payment->currency)->plus(Money::sum($refunds, $payment->currency));
    }

    /**
     * The currency of a payment and its rate to the main currency.
     *
     * @return array{0: string, 1: string}
     */
    public function rateFor(Hotel $hotel, ?string $currency): array
    {
        $currency = $currency === null || $currency === '' ? $hotel->currency : strtoupper($currency);

        if ($currency === $hotel->currency) {
            return [$currency, '1'];
        }

        if ($currency !== $hotel->second_currency || $hotel->exchange_rate === null) {
            throw ValidationException::withMessages(['currency' => __('billing.errors.currency')]);
        }

        return [$currency, (string) $hotel->exchange_rate];
    }

    private function inMainCurrency(Money $amount, string $rate, string $mainCurrency): Money
    {
        return Money::of($amount->amount()->multipliedBy($rate), $mainCurrency);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function write(Booking $booking, Folio $folio, array $attributes, User $actor): Payment
    {
        $payment = new Payment;
        $payment->forceFill([
            ...$attributes,
            'booking_id' => $booking->id,
            'folio_id' => $folio->id,
            'business_date' => $this->clock->today()->toDateString(),
            'received_by' => $actor->id,
        ])->save();

        $this->status->sync($booking);

        return $payment;
    }

    /**
     * What a refund or reversal takes over from the row it belongs to.
     *
     * @return array<string, mixed>
     */
    private function copied(Payment $payment): array
    {
        return [
            'parent_id' => $payment->id,
            'payment_method_id' => $payment->payment_method_id,
            'method_name' => $payment->method_name,
            'method_type' => $payment->method_type,
            'currency' => $payment->currency,
            'exchange_rate' => (string) $payment->exchange_rate,
            'reference' => $payment->reference,
            'is_deposit' => $payment->is_deposit,
            'is_vcc' => $payment->is_vcc,
        ];
    }

    private function ensureNotReversed(Payment $payment): void
    {
        if (Payment::query()->where('parent_id', $payment->id)->where('kind', PaymentKind::Reversal->value)->exists()) {
            throw BillingRefused::because('already_reversed');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(Payment $payment, Folio $folio): array
    {
        return [
            'bill' => $folio->position,
            'receipt' => $payment->receipt_number,
            'method' => $payment->method_name,
            'amount' => (string) $payment->amount,
            'currency' => $payment->currency,
            'hotel_amount' => (string) $payment->hotel_amount,
        ];
    }
}
