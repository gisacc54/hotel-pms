<?php

namespace App\Http\Requests\Admin\Billing;

use App\Enums\Permission;
use App\Rules\MoneyAmount;
use App\Support\Hotel\CurrentHotel;
use App\Support\Hotel\HotelClock;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A payout an OTA made for a booking it collected (FR-7.14): the amount, the date it reached the
 * bank (not in the future) and the bank or OTA reference.
 */
class OtaPayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::RecordPayments);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', MoneyAmount::positive(app(CurrentHotel::class)->hotel()->currency)],
            'received_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.app(HotelClock::class)->today()->toDateString()],
            'reference' => ['nullable', 'string', 'max:100'],
        ];
    }
}
