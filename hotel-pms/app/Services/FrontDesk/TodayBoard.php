<?php

namespace App\Services\FrontDesk;

use App\Enums\BookingRoomStatus;
use App\Enums\BookingStatus;
use App\Enums\HousekeepingStatus;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\Billing\BillingTotals;
use App\Services\Inventory\AvailabilityService;
use App\Support\Hotel\HotelClock;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The front desk's day (FR-5.1): arrivals, departures and guests in the house, tonight's
 * occupancy per room type, unpaid balances, rooms to clean and the latest booking activity, in
 * the hotel's calendar (rule 4).
 */
final class TodayBoard
{
    public function __construct(
        private readonly HotelClock $clock,
        private readonly AvailabilityService $availability,
        private readonly BillingTotals $billing,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function bookings(): array
    {
        $today = $this->clock->today();
        $date = $today->toDateString();
        $grid = $this->availability->forRange($today, $today);
        $types = RoomType::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'code']);

        $perType = $types->map(fn (RoomType $type): array => [
            'id' => $type->id,
            'name' => $type->name,
            'code' => $type->code,
            ...Arr::only($grid[$type->id][$date] ?? ['capacity' => 0, 'blocked' => 0, 'booked' => 0, 'available' => 0], ['capacity', 'blocked', 'booked', 'available']),
        ])->values();

        $arrivals = $this->withRooms(Booking::query()->where('arrival', $date)->whereIn('status', [BookingStatus::Confirmed->value, BookingStatus::CheckedIn->value])
            ->orderByRaw('arrival_time IS NULL, arrival_time')->orderBy('number'), $date);
        $departures = $this->withRooms(Booking::query()->where('departure', $date)->whereIn('status', [BookingStatus::CheckedIn->value, BookingStatus::CheckedOut->value])
            ->orderBy('status')->orderBy('number'), $date);
        $inHouse = $this->withRooms(Booking::query()->where('status', BookingStatus::CheckedIn->value)->orderBy('departure')->orderBy('number'), $date);

        return [
            'date' => $date,
            'occupancy' => [
                'capacity' => $perType->sum('capacity'),
                'blocked' => $perType->sum('blocked'),
                'sold' => $perType->sum('booked'),
                'free' => $perType->sum(fn (array $type): int => max(0, $type['available'])),
            ],
            'room_types' => $perType->all(),
            'arrivals' => $arrivals,
            'departures' => $departures,
            'in_house' => $inHouse,
            'counts' => [
                'arrivals' => count($arrivals),
                'arrivals_done' => collect($arrivals)->where('status', BookingStatus::CheckedIn->value)->count(),
                'departures' => count($departures),
                'departures_done' => collect($departures)->where('status', BookingStatus::CheckedOut->value)->count(),
                'in_house' => count($inHouse),
                'in_house_guests' => collect($inHouse)->sum(fn (array $booking): int => $booking['adults'] + $booking['children']),
            ],
        ];
    }

    /**
     * Dirty rooms, empty ones first (they are needed for today's arrivals), then by number.
     *
     * @return list<array<string, mixed>>
     */
    public function roomsToClean(): array
    {
        $date = $this->clock->today()->toDateString();
        $occupied = $this->roomsWithGuestsTonight($date);
        $arriving = DB::table('room_assignments AS a')
            ->join('booking_rooms AS br', 'br.id', '=', 'a.booking_room_id')
            ->join('bookings AS b', 'b.id', '=', 'br.booking_id')
            ->whereNull('a.released_at')->where('b.status', BookingStatus::Confirmed->value)->where('b.arrival', $date)
            ->pluck('a.room_id')->map(fn ($id): int => (int) $id)->all();

        return Room::query()->with('roomType:id,code')->where('is_active', true)->where('housekeeping_status', HousekeepingStatus::Dirty->value)
            ->get()
            ->map(fn (Room $room): array => [
                'id' => $room->id,
                'number' => $room->number,
                'floor' => $room->floor,
                'type' => $room->roomType?->code,
                'occupied' => in_array($room->id, $occupied, true),
                'arrival_today' => in_array($room->id, $arriving, true),
                'since' => $room->housekeeping_changed_at?->toIso8601String(),
            ])
            ->sortBy([['occupied', 'asc'], ['arrival_today', 'desc'], ['number', 'asc']])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentActivity(int $limit = 8): array
    {
        $labels = Arr::dot((array) __('activity.events'));

        return ActivityLog::query()->with('user:id,name')->where('subject_type', 'booking')
            ->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get()
            ->map(fn (ActivityLog $entry): array => [
                'id' => $entry->id,
                'event' => $entry->event,
                'label' => $labels[$entry->event] ?? $entry->event,
                'booking_id' => $entry->subject_id,
                'number' => $entry->subject_label,
                'user' => $entry->user?->name,
                'created_at' => $entry->created_at?->toIso8601String(),
            ])->all();
    }

    /**
     * Guests who still owe money (FR-5.1): bookings in the house and those checked out today with a
     * balance due, largest first.
     *
     * @return list<array{id: int, number: string, guest: string, status: string, departure: string, balance: string}>
     */
    public function unpaidBalances(): array
    {
        [$from, $until] = $this->clock->utcRange($this->clock->today()->toDateString(), $this->clock->today()->toDateString());
        $bookings = Booking::query()->with('guest:id,first_name,last_name')
            ->where(fn (Builder $query) => $query->where('status', BookingStatus::CheckedIn->value)
                ->orWhere(fn (Builder $query) => $query->where('status', BookingStatus::CheckedOut->value)->where('checked_out_at', '>=', $from)->where('checked_out_at', '<', $until)))
            ->get(['id', 'number', 'guest_id', 'status', 'departure', 'currency'])
            ->keyBy('id');
        $balances = $this->billing->balances($bookings->keys()->all());

        return collect($balances)
            ->filter(fn (string $balance, int $id): bool => Money::of($balance, $bookings[$id]->currency)->isPositive())
            ->sortByDesc(fn (string $balance, int $id): float => (float) $balance)
            ->map(fn (string $balance, int $id): array => [
                'id' => $id,
                'number' => $bookings[$id]->number,
                'guest' => $bookings[$id]->guest?->fullName() ?? '',
                'status' => $bookings[$id]->status->value,
                'departure' => $bookings[$id]->departure->toDateString(),
                'balance' => $balance,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  Builder<Booking>  $query
     * @return list<array<string, mixed>>
     */
    private function withRooms(Builder $query, string $date): array
    {
        $bookings = $query->with(['guest:id,first_name,last_name', 'rooms.roomType:id,code'])->get();
        $assigned = $this->assignedRooms($bookings->flatMap(fn (Booking $booking): Collection => $booking->rooms)->pluck('id')->all(), $date);

        return $bookings->map(fn (Booking $booking): array => [
            'id' => $booking->id,
            'number' => $booking->number,
            'guest' => $booking->guest->fullName(),
            'status' => $booking->status->value,
            'source' => $booking->source->value,
            'ota_name' => $booking->ota_name,
            'arrival' => $booking->arrival->toDateString(),
            'departure' => $booking->departure->toDateString(),
            'arrival_time' => $booking->arrival_time,
            'adults' => $booking->adults,
            'children' => $booking->children,
            'rooms' => $booking->rooms->filter(fn (BookingRoom $room): bool => $room->status === BookingRoomStatus::Active)->map(fn (BookingRoom $room): array => [
                'type' => $room->roomType?->code,
                'number' => $assigned[$room->id] ?? null,
            ])->values()->all(),
        ])->all();
    }

    /**
     * The room number each booking room holds on $date (or its latest segment before it).
     *
     * @param  list<int>  $bookingRoomIds
     * @return array<int, string>
     */
    private function assignedRooms(array $bookingRoomIds, string $date): array
    {
        if ($bookingRoomIds === []) {
            return [];
        }

        return DB::table('room_assignments AS a')
            ->join('rooms AS r', 'r.id', '=', 'a.room_id')
            ->whereIn('a.booking_room_id', $bookingRoomIds)
            ->whereNull('a.released_at')
            ->whereRaw('lower(a.stay) <= ?::date', [$date])
            ->orderByRaw('lower(a.stay)')
            ->get(['a.booking_room_id', 'r.number'])
            ->mapWithKeys(fn ($row): array => [(int) $row->booking_room_id => $row->number])
            ->all();
    }

    /**
     * Rooms held tonight by guests who are in the house.
     *
     * @return list<int>
     */
    private function roomsWithGuestsTonight(string $date): array
    {
        return DB::table('room_assignments AS a')
            ->join('booking_rooms AS br', 'br.id', '=', 'a.booking_room_id')
            ->join('bookings AS b', 'b.id', '=', 'br.booking_id')
            ->whereNull('a.released_at')
            ->where('b.status', BookingStatus::CheckedIn->value)
            ->whereRaw('a.stay @> ?::date', [$date])
            ->pluck('a.room_id')->map(fn ($id): int => (int) $id)->all();
    }
}
