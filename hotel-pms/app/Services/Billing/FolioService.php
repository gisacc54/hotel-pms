<?php

namespace App\Services\Billing;

use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\Folio;
use App\Models\User;
use App\Services\Bookings\BookingInventory;
use App\Support\Activity\ActivityLogger;

/**
 * A booking's bills (FR-7.12): more bills for a company or a second guest, who each is billed
 * to, and which bill each room's nights are charged to. Issued invoices keep the details they
 * were issued with; changing them later does not change an invoice.
 */
final class FolioService
{
    private const BILL_TO = ['bill_to_name', 'bill_to_company', 'bill_to_tax_number', 'bill_to_address', 'bill_to_email'];

    public function __construct(
        private readonly BookingInventory $bookings,
        private readonly PaymentStatusSync $status,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * @param  array{bill_to_name: string, bill_to_company?: bool, bill_to_tax_number?: string|null, bill_to_address?: string|null, bill_to_email?: string|null}  $billTo
     */
    public function add(Booking $booking, array $billTo, User $actor): Folio
    {
        return $this->bookings->locked($booking, function (Booking $booking) use ($billTo, $actor): Folio {
            $folio = new Folio(array_intersect_key($billTo, array_flip(self::BILL_TO)));
            $folio->forceFill([
                'booking_id' => $booking->id,
                'position' => (int) Folio::query()->where('booking_id', $booking->id)->max('position') + 1,
            ])->save();

            $this->activity->log('folio.created', $booking, properties: ['bill' => $folio->position, 'bill_to' => $folio->bill_to_name], actor: $actor);

            return $folio;
        });
    }

    /**
     * @param  array<string, mixed>  $billTo
     */
    public function update(Folio $folio, array $billTo, User $actor): Folio
    {
        return $this->bookings->locked($folio->booking, function (Booking $booking) use ($folio, $billTo, $actor): Folio {
            $folio = Folio::query()->findOrFail($folio->id);
            $folio->fill(array_intersect_key($billTo, array_flip(self::BILL_TO)));

            if ($folio->isDirty()) {
                $old = array_intersect_key($folio->getOriginal(), $folio->getDirty());
                $new = $folio->getDirty();
                $folio->save();
                $this->activity->log('folio.updated', $booking, old: $old, new: $new, properties: ['bill' => $folio->position], actor: $actor);
            }

            return $folio;
        });
    }

    /**
     * Charge a room's nights to another bill of the booking (null = the main bill).
     */
    public function route(BookingRoom $bookingRoom, ?Folio $folio, User $actor): void
    {
        $this->bookings->locked($bookingRoom->booking, function (Booking $booking) use ($bookingRoom, $folio, $actor): void {
            if ($folio !== null && $folio->booking_id !== $booking->id) {
                throw BillingRefused::because('move_target');
            }

            $target = $folio === null || $folio->isMain() ? null : $folio->id;
            $bookingRoom = BookingRoom::query()->findOrFail($bookingRoom->id);

            if ($bookingRoom->folio_id === $target) {
                return;
            }

            $from = $bookingRoom->folio_id === null ? 1 : (int) Folio::query()->whereKey($bookingRoom->folio_id)->value('position');
            $bookingRoom->forceFill(['folio_id' => $target])->save();

            $this->activity->log('folio.room_routed', $booking, properties: [
                'position' => $bookingRoom->position,
                'from' => $from,
                'to' => $folio?->position ?? 1,
            ], actor: $actor);

            $this->status->sync($booking);
        });
    }
}
