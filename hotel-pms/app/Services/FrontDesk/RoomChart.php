<?php

namespace App\Services\FrontDesk;

use App\Enums\BookingRoomStatus;
use App\Enums\BookingStatus;
use App\Models\Room;
use App\Support\Hotel\CurrentHotel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The room chart (FR-4.12): every active room by day, the stays and blocks holding it (from
 * room_assignments), and the booked rooms that have no room yet.
 */
final class RoomChart
{
    public function __construct(private readonly CurrentHotel $currentHotel) {}

    /**
     * @return array{rooms: list<array<string, mixed>>, segments: list<array<string, mixed>>, unassigned: list<array<string, mixed>>}
     */
    public function build(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $hotelId = $this->currentHotel->id();
        [$first, $end] = [$from->toDateString(), $to->addDay()->toDateString()];

        $rooms = Room::query()->with('roomType:id,name,code,sort_order')->where('is_active', true)->get()
            ->sortBy(fn (Room $room): array => [$room->roomType?->sort_order, $room->roomType?->name, $room->sort_order, $room->number])
            ->map(fn (Room $room): array => [
                'id' => $room->id,
                'number' => $room->number,
                'floor' => $room->floor,
                'type_id' => $room->room_type_id,
                'type_code' => $room->roomType?->code,
                'type_name' => $room->roomType?->name,
                'status' => $room->housekeeping_status->value,
            ])->values()->all();

        $segments = collect(DB::select(<<<'SQL'
            SELECT a.id, a.room_id, a.kind, lower(a.stay)::text AS start, upper(a.stay)::text AS "end",
                rb.id AS block_id, rb.reason,
                br.id AS booking_room_id, br.position, b.id AS booking_id, b.number, b.status, b.source,
                g.first_name, g.last_name
            FROM room_assignments AS a
            LEFT JOIN room_blocks AS rb ON rb.id = a.room_block_id
            LEFT JOIN booking_rooms AS br ON br.id = a.booking_room_id
            LEFT JOIN bookings AS b ON b.id = br.booking_id
            LEFT JOIN guests AS g ON g.id = b.guest_id
            WHERE a.hotel_id = ? AND a.released_at IS NULL AND a.stay && daterange(?::date, ?::date, '[)')
                AND (a.kind = 'block' OR b.status IN ('confirmed', 'checked_in', 'checked_out'))
            ORDER BY a.room_id, lower(a.stay)
            SQL, [$hotelId, $first, $end]))->map(fn (object $row): array => [
            'id' => (int) $row->id,
            'room_id' => (int) $row->room_id,
            'kind' => $row->kind,
            'start' => $row->start,
            'end' => $row->end,
            'block' => $row->kind === 'block' ? ['id' => (int) $row->block_id, 'reason' => $row->reason] : null,
            'booking' => $row->kind === 'booking' ? [
                'id' => (int) $row->booking_id,
                'booking_room_id' => (int) $row->booking_room_id,
                'position' => (int) $row->position,
                'number' => $row->number,
                'status' => $row->status,
                'source' => $row->source,
                'guest' => trim($row->first_name.' '.$row->last_name),
            ] : null,
        ])->all();

        $unassigned = collect(DB::select(<<<'SQL'
            SELECT br.id AS booking_room_id, br.position, br.room_type_id, br.arrival::text AS arrival, br.departure::text AS departure,
                b.id AS booking_id, b.number, b.status, g.first_name, g.last_name
            FROM booking_rooms AS br
            JOIN bookings AS b ON b.id = br.booking_id
            JOIN guests AS g ON g.id = b.guest_id
            WHERE br.hotel_id = ? AND br.status = ? AND b.status IN (?, ?) AND br.stay && daterange(?::date, ?::date, '[)')
                AND NOT EXISTS (SELECT 1 FROM room_assignments AS a WHERE a.booking_room_id = br.id AND a.released_at IS NULL)
            ORDER BY br.room_type_id, br.arrival, b.number
            SQL, [$hotelId, BookingRoomStatus::Active->value, BookingStatus::Confirmed->value, BookingStatus::CheckedIn->value, $first, $end]))
            ->map(fn (object $row): array => [
                'booking_room_id' => (int) $row->booking_room_id,
                'type_id' => $row->room_type_id !== null ? (int) $row->room_type_id : null,
                'start' => $row->arrival,
                'end' => $row->departure,
                'booking' => [
                    'id' => (int) $row->booking_id,
                    'booking_room_id' => (int) $row->booking_room_id,
                    'position' => (int) $row->position,
                    'number' => $row->number,
                    'status' => $row->status,
                    'guest' => trim($row->first_name.' '.$row->last_name),
                ],
            ])->all();

        return ['rooms' => $rooms, 'segments' => $segments, 'unassigned' => $unassigned];
    }
}
