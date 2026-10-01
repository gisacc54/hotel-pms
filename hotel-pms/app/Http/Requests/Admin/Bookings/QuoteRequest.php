<?php

namespace App\Http\Requests\Admin\Bookings;

use App\Enums\Permission;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Price some booking rooms without saving (the booking form's live quote).
 */
class QuoteRequest extends FormRequest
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
        return [
            ...$this->roomRules(),
            'booking_id' => ['nullable', 'integer', Rule::exists('bookings', 'id')->where('hotel_id', app(CurrentHotel::class)->id())],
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
