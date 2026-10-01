<?php

namespace App\Services\Bookings;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Services\Inventory\InventoryTransaction;
use App\Support\Activity\ActivityLogger;
use App\Support\Hotel\HotelClock;

/**
 * Cancellations and no-shows (FR-4.8, FR-4.14). The booking is never deleted (rule 6): its status
 * changes, the fee from the cancellation policy is recorded (charged with billing, M4) unless
 * staff waive it, its rooms are released, and availability goes back on sale (AvailabilityChanged).
 */
final class BookingCancellationService
{
    public function __construct(
        private readonly BookingInventory $bookings,
        private readonly InventoryTransaction $inventory,
        private readonly CancellationFees $fees,
        private readonly ActivityLogger $activity,
        private readonly HotelClock $clock,
    ) {}

    /**
     * Cancel a confirmed direct booking. OTA bookings are cancelled on the OTA (FR-4.9); the
     * cancellation reaches the PMS through Channex.
     *
     * @throws BookingNotChangeable
     */
    public function cancel(Booking $booking, ?string $reason, bool $waiveFee, ?User $actor): Booking
    {
        return $this->bookings->locked($booking, function (Booking $booking) use ($reason, $waiveFee, $actor): Booking {
            if ($booking->isOta()) {
                throw BookingNotChangeable::because('ota_cancel');
            }

            $this->ensureConfirmed($booking);
            $fee = $this->fees->forBooking($booking);

            return $this->release($booking, 'booking_cancelled', function () use ($booking, $reason, $waiveFee, $fee, $actor): void {
                $booking->forceFill([
                    'status' => BookingStatus::Cancelled,
                    'cancelled_at' => now(),
                    'cancelled_by' => $actor?->id,
                    'cancellation_reason' => $reason,
                    'cancellation_fee' => $waiveFee ? '0' : $fee->amount->toDecimal(),
                ])->save();

                $this->activity->log('booking.cancelled', $booking, properties: [
                    'reason' => $reason,
                    'fee' => $booking->cancellation_fee,
                    'policy_fee' => $fee->amount->toDecimal(),
                    'fee_waived' => $waiveFee && $fee->amount->isPositive(),
                ], actor: $actor);
            });
        });
    }

    /**
     * Mark a confirmed booking as a no-show, from its arrival date on. The policy's fee applies
     * without a free period (none is computed for OTA bookings: the OTA's policy applies).
     *
     * @throws BookingNotChangeable
     */
    public function markNoShow(Booking $booking, bool $waiveFee, ?User $actor): Booking
    {
        return $this->bookings->locked($booking, function (Booking $booking) use ($waiveFee, $actor): Booking {
            $this->ensureConfirmed($booking);

            if ($this->clock->today()->toDateString() < $booking->arrival->toDateString()) {
                throw BookingNotChangeable::because('no_show_early', ['date' => $booking->arrival->toDateString()]);
            }

            $fee = $this->fees->forBooking($booking, noShow: true);

            return $this->release($booking, 'booking_no_show', function () use ($booking, $waiveFee, $fee, $actor): void {
                $booking->forceFill([
                    'status' => BookingStatus::NoShow,
                    'no_show_at' => now(),
                    'no_show_by' => $actor?->id,
                    'cancellation_fee' => $waiveFee ? '0' : $fee->amount->toDecimal(),
                ])->save();

                $this->activity->log('booking.no_show', $booking, properties: [
                    'fee' => $booking->cancellation_fee,
                    'policy_fee' => $fee->amount->toDecimal(),
                    'fee_waived' => $waiveFee && $fee->amount->isPositive(),
                ], actor: $actor);
            });
        });
    }

    /**
     * @throws BookingNotChangeable
     */
    private function ensureConfirmed(Booking $booking): void
    {
        if ($booking->status !== BookingStatus::Confirmed) {
            throw BookingNotChangeable::because('not_confirmed', ['status' => $booking->status->label()]);
        }
    }

    /**
     * Apply $change and give the booking's rooms back to availability, in one inventory change.
     *
     * @param  callable(): void  $change
     */
    private function release(Booking $booking, string $reason, callable $change): Booking
    {
        $nights = $this->bookings->nightsHeld($booking);
        $apply = function () use ($booking, $reason, $change): Booking {
            $change();
            $this->bookings->releaseAssignments($booking->rooms()->pluck('id')->all(), $reason);

            return $booking;
        };

        if ($nights === null) {
            return $apply();
        }

        return $this->inventory->run($this->bookings->typesHeld($booking), $nights[0], $nights[1], $reason, $apply);
    }
}
