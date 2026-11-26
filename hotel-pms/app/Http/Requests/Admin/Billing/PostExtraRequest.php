<?php

namespace App\Http\Requests\Admin\Billing;

use App\Enums\Permission;
use App\Models\Booking;
use App\Rules\MoneyAmount;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An extra posted to a bill (FR-7.2): an active extra, a quantity, the service date and, to charge
 * another price than the set one, a price per unit.
 */
class PostExtraRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageBookings);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['unit_price' => $this->unit_price === '' ? null : $this->unit_price]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var Booking $booking */
        $booking = $this->route('booking');
        $hotel = app(CurrentHotel::class)->hotel();

        return [
            'folio_id' => ['nullable', 'integer', Rule::exists('folios', 'id')->where('booking_id', $booking->id)],
            'extra_id' => ['required', 'integer', Rule::exists('extras', 'id')->where('hotel_id', $hotel->id)->where('is_active', true)],
            'quantity' => ['required', 'integer', 'between:1,999'],
            'unit_price' => ['nullable', MoneyAmount::nonNegative($hotel->currency)],
            'service_date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
