<?php

namespace App\Services\Inventory;

use App\Support\Hotel\CurrentHotel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Availability per room type per night (rule 1, FR-3.6): active rooms − blocked rooms − booked
 * rooms, always calculated, never stored or typed in. One query serves the calendar (FR-3.1),
 * inventory checks (InventoryTransaction), the booking screens and, from M5, the Channex sync.
 *
 * A booked night counts against the type of the room assigned to it that night (an upgrade uses
 * up the upgraded type), otherwise against the type it was sold as. Only confirmed and
 * checked-in bookings hold rooms; cancelled and no-show ones, and nights removed by an early
 * departure, are free again. The result can be negative when an OTA oversold (never refused).
 *
 * Raw SQL skips the Eloquent hotel scope, so hotel_id is bound explicitly (rule 2).
 */
class AvailabilityService
{
    public function __construct(private readonly CurrentHotel $currentHotel) {}

    /**
     * @param  list<int>|null  $roomTypeIds  null = every room type of the hotel
     * @return array<int, array<string, array{capacity: int, blocked: int, booked: int, available: int}>> [room type id][Y-m-d]
     */
    public function forRange(CarbonImmutable $from, CarbonImmutable $to, ?array $roomTypeIds = null): array
    {
        if ($roomTypeIds === []) {
            return [];
        }

        $hotelId = $this->currentHotel->id();
        [$first, $last] = [$from->toDateString(), $to->toDateString()];
        $types = $roomTypeIds === null ? null : '{'.implode(',', array_map('intval', $roomTypeIds)).'}';

        $rows = DB::select(<<<'SQL'
            WITH days AS (
                SELECT g::date AS night FROM generate_series(?::date, ?::date, interval '1 day') AS g
            ),
            capacity AS (
                SELECT room_type_id, count(*) AS n
                FROM rooms
                WHERE hotel_id = ? AND is_active
                GROUP BY room_type_id
            ),
            blocked AS (
                SELECT r.room_type_id, g::date AS night, count(*) AS n
                FROM room_assignments AS a
                JOIN rooms AS r ON r.id = a.room_id AND r.is_active
                CROSS JOIN LATERAL generate_series(greatest(lower(a.stay), ?::date), least(upper(a.stay) - 1, ?::date), interval '1 day') AS g
                WHERE a.hotel_id = ? AND a.kind = 'block' AND a.released_at IS NULL
                    AND a.stay && daterange(?::date, ?::date, '[]')
                GROUP BY r.room_type_id, g::date
            ),
            booked AS (
                SELECT coalesce(assigned.room_type_id, n.room_type_id) AS room_type_id, n.date AS night, count(*) AS n
                FROM booking_room_nights AS n
                JOIN booking_rooms AS br ON br.id = n.booking_room_id AND br.status = 'active'
                JOIN bookings AS b ON b.id = br.booking_id AND b.status IN ('confirmed', 'checked_in')
                LEFT JOIN room_assignments AS a ON a.booking_room_id = br.id AND a.released_at IS NULL AND a.stay @> n.date
                LEFT JOIN rooms AS assigned ON assigned.id = a.room_id
                WHERE n.hotel_id = ? AND n.date BETWEEN ?::date AND ?::date
                GROUP BY 1, 2
            )
            SELECT t.id AS room_type_id, days.night::text AS night,
                coalesce(capacity.n, 0) AS capacity, coalesce(blocked.n, 0) AS blocked, coalesce(booked.n, 0) AS booked
            FROM room_types AS t
            CROSS JOIN days
            LEFT JOIN capacity ON capacity.room_type_id = t.id
            LEFT JOIN blocked ON blocked.room_type_id = t.id AND blocked.night = days.night
            LEFT JOIN booked ON booked.room_type_id = t.id AND booked.night = days.night
            WHERE t.hotel_id = ? AND (?::bigint[] IS NULL OR t.id = ANY(?::bigint[]))
            ORDER BY t.id, days.night
            SQL, [$first, $last, $hotelId, $first, $last, $hotelId, $first, $last, $hotelId, $first, $last, $hotelId, $types, $types]);

        $grid = [];

        foreach ($rows as $row) {
            $capacity = (int) $row->capacity;
            $blocked = (int) $row->blocked;
            $booked = (int) $row->booked;

            $grid[(int) $row->room_type_id][$row->night] = [
                'capacity' => $capacity,
                'blocked' => $blocked,
                'booked' => $booked,
                'available' => $capacity - $blocked - $booked,
            ];
        }

        return $grid;
    }
}
