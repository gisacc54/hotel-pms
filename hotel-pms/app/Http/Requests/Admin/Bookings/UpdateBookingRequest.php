<?php

namespace App\Http\Requests\Admin\Bookings;

use App\Enums\BookingRoomStatus;
use App\Enums\BookingSource;
use App\Enums\Permission;
use App\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A changed stay (FR-4.7): the complete new list of rooms; rooms.*.id keeps an existing room of
 * this booking (and its assigned room when still possible). Prices are never posted.
 */
class UpdateBookingRequest extends FormRequest
{
    use ValidatesBookingRooms;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageBookings);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var Booking $booking */
        $booking = $this->route('booking');
        $direct = array_values(array_filter(BookingSource::values(), fn (string $source): bool => $source !== BookingSource::Ota->value));

        return [
            'source' => ['sometimes', 'required', Rule::in($direct)],
            ...$this->roomRules(),
            'rooms.*.id' => ['nullable', 'integer', 'distinct', Rule::exists('booking_rooms', 'id')->where('booking_id', $booking->id)->where('status', BookingRoomStatus::Active->value)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->roomMessages();
    }
}
