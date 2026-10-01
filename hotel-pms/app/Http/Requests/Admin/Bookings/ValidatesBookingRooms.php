<?php

namespace App\Http\Requests\Admin\Bookings;

use App\Models\RoomType;
use App\Support\Hotel\CurrentHotel;
use App\Support\Hotel\HotelClock;
use Illuminate\Validation\Rule;

/**
 * Rules for the rooms of a booking (FR-4.1, FR-4.13): an active room type, an active rate plan of
 * that type, nights inside the horizon, and guests within the room type's limits.
 */
trait ValidatesBookingRooms
{
    /**
     * @return array<string, list<mixed>>
     */
    protected function roomRules(bool $allowPastArrival = false): array
    {
        $hotelId = app(CurrentHotel::class)->id();
        $clock = app(HotelClock::class);
        $today = $clock->today()->toDateString();
        $lastDeparture = $clock->horizonEnd()->addDay()->toDateString();
        $types = RoomType::query()->whereKey(collect((array) $this->input('rooms', []))->pluck('room_type_id')->filter(fn ($id) => is_numeric($id))->all())->get()->keyBy('id');

        $rules = [
            'rooms' => ['required', 'array', 'min:1', 'max:20'],
        ];

        foreach ((array) $this->input('rooms', []) as $index => $room) {
            $type = is_array($room) && is_numeric($room['room_type_id'] ?? null) ? $types->get((int) $room['room_type_id']) : null;

            $rules["rooms.{$index}.room_type_id"] = ['required', 'integer', Rule::exists('room_types', 'id')->where('hotel_id', $hotelId)->where('is_active', true)];
            $rules["rooms.{$index}.rate_plan_id"] = [
                'required', 'integer',
                Rule::exists('rate_plans', 'id')->where('hotel_id', $hotelId)->where('is_active', true)->where('room_type_id', (int) ($room['room_type_id'] ?? 0)),
            ];
            $rules["rooms.{$index}.arrival"] = ['required', 'date_format:Y-m-d', ...($allowPastArrival ? [] : ['after_or_equal:'.$today])];
            $rules["rooms.{$index}.departure"] = ['required', 'date_format:Y-m-d', "after:rooms.{$index}.arrival", 'before_or_equal:'.$lastDeparture];
            $rules["rooms.{$index}.adults"] = ['required', 'integer', 'min:1', 'max:'.($type?->max_adults ?? 18)];
            $rules["rooms.{$index}.children"] = ['nullable', 'integer', 'min:0', 'max:'.($type?->max_children ?? 18)];
            $rules["rooms.{$index}.infants"] = ['nullable', 'integer', 'min:0', 'max:'.($type?->max_infants ?? 18)];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function roomMessages(): array
    {
        return [
            'rooms.*.rate_plan_id.exists' => __('bookings.errors.rate_plan'),
            'rooms.*.arrival.after_or_equal' => __('bookings.errors.arrival_past'),
            'rooms.*.departure.before_or_equal' => __('bookings.errors.horizon'),
        ];
    }
}
