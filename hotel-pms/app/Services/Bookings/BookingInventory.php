<?php

namespace App\Services\Bookings;

use App\Enums\BookingRoomStatus;
use App\Models\Booking;
use App\Models\RoomAssignment;
use App\Services\Inventory\InventoryBusy;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * What every change to an existing booking shares (rule 8): the booking row is locked first (then
 * InventoryTransaction locks the room types), the room types and nights the booking holds now,
 * and releasing its room assignments.
 */
final class BookingInventory
{
    /**
     * Run $change with the booking row locked and read fresh, so two desks cannot change (or
     * cancel) the same booking at once.
     *
     * @template TResult
     *
     * @param  callable(Booking): TResult  $change
     * @return TResult
     */
    public function locked(Booking $booking, callable $change): mixed
    {
        try {
            return DB::transaction(function () use ($booking, $change): mixed {
                DB::statement("SET LOCAL lock_timeout = '5s'");

                return $change(Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail());
            }, 3);
        } catch (QueryException $e) {
            throw InventoryBusy::causedBy($e) ? InventoryBusy::make($e) : $e;
        }
    }

    /**
     * Room types whose availability the booking's active rooms use now: the types sold and the
     * types of the rooms assigned (an upgrade counts against the assigned room's type).
     *
     * @return list<int>
     */
    public function typesHeld(Booking $booking): array
    {
        $sold = $booking->rooms()->where('status', BookingRoomStatus::Active->value)->pluck('room_type_id')->filter()->all();
        $assigned = RoomAssignment::query()
            ->join('rooms', 'rooms.id', '=', 'room_assignments.room_id')
            ->join('booking_rooms', 'booking_rooms.id', '=', 'room_assignments.booking_room_id')
            ->where('booking_rooms.booking_id', $booking->id)
            ->whereNull('room_assignments.released_at')
            ->pluck('rooms.room_type_id')
            ->all();

        return array_values(array_unique(array_map('intval', [...$sold, ...$assigned])));
    }

    /**
     * The first and last night of the booking's active rooms, or null when it holds none.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    public function nightsHeld(Booking $booking): ?array
    {
        $range = $booking->rooms()->reorder()->where('status', BookingRoomStatus::Active->value)
            ->selectRaw('min(arrival)::text AS first, (max(departure) - 1)::text AS last')
            ->toBase()->first();

        return $range?->first === null ? null : [
            CarbonImmutable::createFromFormat('!Y-m-d', $range->first),
            CarbonImmutable::createFromFormat('!Y-m-d', $range->last),
        ];
    }

    /**
     * Free the rooms held for these booking rooms (never deleted: released with a reason).
     *
     * @param  list<int>  $bookingRoomIds
     */
    public function releaseAssignments(array $bookingRoomIds, string $reason): void
    {
        if ($bookingRoomIds === []) {
            return;
        }

        RoomAssignment::query()->whereIn('booking_room_id', $bookingRoomIds)->whereNull('released_at')
            ->update(['released_at' => now(), 'release_reason' => $reason, 'updated_at' => now()]);
    }
}
