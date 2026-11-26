<?php

namespace App\Http\Requests\Admin\Billing;

use App\Enums\Permission;
use App\Models\Booking;
use App\Rules\MoneyAmount;
use App\Rules\Percentage;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A discount on a bill (FR-7.10): a percentage (up to 2 decimals) or an amount, with a reason.
 * The role limit is checked by ChargeService against the bill's charges.
 */
class GiveDiscountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::GiveDiscounts);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var Booking $booking */
        $booking = $this->route('booking');
        $currency = app(CurrentHotel::class)->hotel()->currency;

        return [
            'folio_id' => ['nullable', 'integer', Rule::exists('folios', 'id')->where('booking_id', $booking->id)],
            'mode' => ['required', Rule::in(['percent', 'amount'])],
            'value' => $this->input('mode') === 'percent'
                ? ['required', new Percentage, 'regex:/^\d{1,3}(\.\d{1,2})?$/']
                : ['required', MoneyAmount::positive($currency)],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
