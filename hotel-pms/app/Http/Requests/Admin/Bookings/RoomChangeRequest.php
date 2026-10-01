<?php

namespace App\Http\Requests\Admin\Bookings;

use App\Enums\Permission;
use App\Support\Hotel\CurrentHotel;
use App\Support\Hotel\HotelClock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A booked room's physical room: assigning one before arrival (bookings.manage), moving an
 * in-house guest with a reason and optionally new prices (front_desk.check_in_out), or
 * extending the stay (bookings.manage). The route decides which fields apply.
 */
class RoomChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = $this->route()?->getName() === 'admin.booking_rooms.move' ? Permission::CheckInOut : Permission::ManageBookings;

        return (bool) $this->user()?->can($permission);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'reason' => is_string($this->reason) && trim($this->reason) !== '' ? trim($this->reason) : null,
            'rate_plan_id' => $this->filled('rate_plan_id') ? $this->rate_plan_id : null,
            'override' => $this->boolean('override'),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $hotelId = app(CurrentHotel::class)->id();
        $room = ['required', 'integer', Rule::exists('rooms', 'id')->where('hotel_id', $hotelId)->where('is_active', true)];

        return match ($this->route()?->getName()) {
            'admin.booking_rooms.move' => [
                'room_id' => $room,
                'reason' => ['required', 'string', 'max:255'],
                'rate_plan_id' => ['nullable', 'integer', Rule::exists('rate_plans', 'id')->where('hotel_id', $hotelId)->where('is_active', true)],
                'override' => ['boolean'],
            ],
            'admin.booking_rooms.extend' => [
                'departure' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.app(HotelClock::class)->horizonEnd()->addDay()->toDateString()],
            ],
            default => ['room_id' => $room],
        };
    }
}
