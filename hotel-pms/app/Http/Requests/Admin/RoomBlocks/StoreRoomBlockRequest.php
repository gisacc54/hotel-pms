<?php

namespace App\Http\Requests\Admin\RoomBlocks;

use App\Enums\Permission;
use App\Support\Hotel\CurrentHotel;
use App\Support\Hotel\HotelClock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Block rooms for maintenance (FR-3.5): active rooms of this hotel, first to last night within
 * today … today + 729 in the hotel's calendar, and a reason.
 */
class StoreRoomBlockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageRooms);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'reason' => is_string($this->reason) ? trim($this->reason) : $this->reason,
            'room_ids' => is_array($this->room_ids) ? array_values(array_unique($this->room_ids)) : $this->room_ids,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $hotelId = app(CurrentHotel::class)->id();
        $clock = app(HotelClock::class);
        $today = $clock->today()->toDateString();
        $last = $clock->horizonEnd()->toDateString();

        return [
            'room_ids' => ['required', 'array', 'min:1', 'max:500'],
            'room_ids.*' => ['integer', 'distinct', Rule::exists('rooms', 'id')->where('hotel_id', $hotelId)->where('is_active', true)],
            'first_night' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today, 'before_or_equal:'.$last],
            'last_night' => ['required', 'date_format:Y-m-d', 'after_or_equal:first_night', 'before_or_equal:'.$last],
            'reason' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $clock = app(HotelClock::class);

        return [
            'first_night.after_or_equal' => __('room_blocks.errors.past', ['today' => $clock->today()->toDateString()]),
            'first_night.before_or_equal' => __('room_blocks.errors.horizon', ['last' => $clock->horizonEnd()->toDateString()]),
            'last_night.before_or_equal' => __('room_blocks.errors.horizon', ['last' => $clock->horizonEnd()->toDateString()]),
            'room_ids.*.exists' => __('room_blocks.errors.rooms_inactive'),
        ];
    }
}
