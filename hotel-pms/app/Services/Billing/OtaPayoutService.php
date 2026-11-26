<?php

namespace App\Services\Billing;

use App\Enums\OtaPayoutKind;
use App\Models\Booking;
use App\Models\OtaPayout;
use App\Models\User;
use App\Services\Bookings\BookingInventory;
use App\Support\Activity\ActivityLogger;
use App\Support\Money\Money;
use Illuminate\Validation\ValidationException;

/**
 * Payouts of bookings an OTA collected (FR-7.14): the OTA owes the hotel the room charges less its
 * commission (FR-7.6); staff record what reached the bank. A mistake is cancelled by a reversal
 * with a reason (rule 6).
 */
final class OtaPayoutService
{
    public function __construct(
        private readonly BookingInventory $bookings,
        private readonly FolioStatements $statements,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * @return array{expected: Money, commission: Money, received: Money, outstanding: Money}
     */
    public function summary(Booking $booking): array
    {
        $currency = $booking->currency;
        $prepaid = Money::sum(array_map(fn (FolioStatement $statement): Money => $statement->prepaid(), $this->statements->forBooking($booking)), $currency);
        $commission = Money::of($booking->ota_commission ?? '0', $currency);
        $expected = $prepaid->minus($commission);
        $received = Money::sum(
            OtaPayout::query()->where('booking_id', $booking->id)->pluck('amount')->map(fn ($amount): Money => Money::of((string) $amount, $currency))->all(),
            $currency,
        );

        return [
            'expected' => $expected,
            'commission' => $commission,
            'received' => $received,
            'outstanding' => $expected->minus($received),
        ];
    }

    public function record(Booking $booking, string $amount, string $receivedOn, ?string $reference, User $actor): OtaPayout
    {
        return $this->bookings->locked($booking, function (Booking $booking) use ($amount, $receivedOn, $reference, $actor): OtaPayout {
            if (! $booking->isPrepaidByOta()) {
                throw BillingRefused::because('not_ota_collected');
            }

            $money = Money::of($amount, $booking->currency);

            if (! $money->isPositive()) {
                throw ValidationException::withMessages(['amount' => __('billing.errors.amount_positive')]);
            }

            $payout = $this->write($booking, [
                'kind' => OtaPayoutKind::Payout,
                'amount' => $money->toDecimal(),
                'received_on' => $receivedOn,
                'reference' => $reference,
            ], $actor);

            $this->activity->log('ota_payout.recorded', $booking, properties: ['amount' => $money->toDecimal(), 'received_on' => $receivedOn, 'reference' => $reference], actor: $actor);

            return $payout;
        });
    }

    public function reverse(OtaPayout $payout, string $reason, User $actor): OtaPayout
    {
        return $this->bookings->locked($payout->booking, function (Booking $booking) use ($payout, $reason, $actor): OtaPayout {
            $payout = OtaPayout::query()->findOrFail($payout->id);

            if ($payout->kind === OtaPayoutKind::Reversal || OtaPayout::query()->where('parent_id', $payout->id)->exists()) {
                throw BillingRefused::because('already_reversed');
            }

            $row = $this->write($booking, [
                'kind' => OtaPayoutKind::Reversal,
                'parent_id' => $payout->id,
                'amount' => Money::zero($booking->currency)->minus(Money::of($payout->amount, $booking->currency))->toDecimal(),
                'received_on' => $payout->received_on->toDateString(),
                'reference' => $payout->reference,
                'reason' => $reason,
            ], $actor);

            $this->activity->log('ota_payout.reversed', $booking, properties: ['amount' => (string) $payout->amount, 'reason' => $reason], actor: $actor);

            return $row;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function write(Booking $booking, array $attributes, User $actor): OtaPayout
    {
        $payout = new OtaPayout;
        $payout->forceFill([...$attributes, 'booking_id' => $booking->id, 'currency' => $booking->currency, 'recorded_by' => $actor->id])->save();

        return $payout;
    }
}
