<?php

namespace App\Services\Bookings;

use App\Enums\BookingRoomStatus;
use App\Enums\CancellationFeeType;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\CancellationPolicy;
use App\Support\Hotel\HotelClock;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * The cancellation or no-show fee of a booking (FR-4.8, FR-4.14). Each room uses the policy
 * copied onto it when it was booked (BookingService), so later policy edits never change what a
 * guest agreed to; older rooms fall back to their rate plan's current policy.
 *
 * - No policy: free.
 * - "Free until N days before arrival": free up to and including arrival − N days; after that,
 *   and always for a no-show, the fee applies. No N means non-refundable.
 * - Fee: the room's first night, a percentage of the room's amount, or a fixed amount (never
 *   more than the room's amount).
 */
final class CancellationFees
{
    public function __construct(private readonly HotelClock $clock) {}

    /**
     * The policy terms kept on a booking room.
     *
     * @return array{name: string, free_until_days_before: int|null, fee_type: string, fee_percent: string|null, fee_amount: string|null}|null
     */
    public static function terms(?CancellationPolicy $policy): ?array
    {
        return $policy === null ? null : [
            'name' => (string) $policy->name,
            'free_until_days_before' => $policy->free_until_days_before,
            'fee_type' => $policy->fee_type->value,
            'fee_percent' => $policy->fee_percent,
            'fee_amount' => $policy->fee_amount,
        ];
    }

    public function forBooking(Booking $booking, bool $noShow = false): CancellationFee
    {
        if ($booking->isOta()) {
            return new CancellationFee(Money::zero($booking->currency), [], 'ota');
        }

        $booking->loadMissing(['rooms.nights', 'rooms.ratePlan.cancellationPolicy']);
        $today = $this->clock->today()->toDateString();
        $rooms = [];

        foreach ($booking->rooms as $room) {
            if ($room->status !== BookingRoomStatus::Active) {
                continue;
            }

            $policy = $this->policyOf($room);
            $freeUntil = $policy !== null && $policy['free_until_days_before'] !== null
                ? CarbonImmutable::createFromFormat('!Y-m-d', $room->arrival->toDateString())->subDays((int) $policy['free_until_days_before'])->toDateString()
                : null;
            $free = $policy === null || (! $noShow && $freeUntil !== null && $today <= $freeUntil);

            $rooms[] = [
                'booking_room_id' => $room->id,
                'policy' => $policy,
                'free_until' => $freeUntil,
                'amount' => $free ? Money::zero($booking->currency) : $this->fee($policy, $room, $booking->currency),
            ];
        }

        return new CancellationFee(Money::sum(array_column($rooms, 'amount'), $booking->currency), $rooms);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function policyOf(BookingRoom $room): ?array
    {
        if (is_array($room->meta) && array_key_exists('cancellation_policy', $room->meta)) {
            return $room->meta['cancellation_policy'];
        }

        return self::terms($room->ratePlan?->cancellationPolicy);
    }

    /**
     * @param  array<string, mixed>  $policy
     */
    private function fee(array $policy, BookingRoom $room, string $currency): Money
    {
        $amount = Money::of($room->amount, $currency);

        $fee = match (CancellationFeeType::from($policy['fee_type'])) {
            CancellationFeeType::FirstNight => Money::of($room->nights->first()?->price ?? '0', $currency),
            CancellationFeeType::Percent => $amount->percent((string) $policy['fee_percent']),
            CancellationFeeType::Fixed => Money::of((string) $policy['fee_amount'], $currency),
        };

        return $fee->compareTo($amount) > 0 ? $amount : $fee;
    }
}
