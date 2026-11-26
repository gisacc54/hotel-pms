<?php

namespace App\Http\Requests\Admin\Billing;

use App\Enums\Permission;
use App\Models\Booking;
use App\Rules\MoneyAmount;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A payment on a bill (FR-7.3, FR-7.13, FR-7.7): an active method, an amount in the main or the
 * hotel's second currency, a reference, and "charged to the OTA's virtual card" on OTA bookings.
 * Also the deposit taken at check-in (deposit.* in CheckInRequest uses the same rules).
 */
class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::RecordPayments);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'currency' => is_string($this->currency) && $this->currency !== '' ? strtoupper(trim($this->currency)) : null,
            'is_vcc' => $this->boolean('is_vcc'),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var Booking $booking */
        $booking = $this->route('booking');

        return [
            'folio_id' => ['nullable', 'integer', Rule::exists('folios', 'id')->where('booking_id', $booking->id)],
            ...self::paymentRules($this->input('currency'), $booking->isOta()),
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function paymentRules(mixed $currency, bool $ota, string $prefix = ''): array
    {
        $hotel = app(CurrentHotel::class)->hotel();
        $currencies = array_values(array_filter([$hotel->currency, $hotel->second_currency]));
        $amountCurrency = in_array($currency, $currencies, true) ? $currency : $hotel->currency;

        return [
            $prefix.'payment_method_id' => ['required', 'integer', Rule::exists('payment_methods', 'id')->where('hotel_id', $hotel->id)->where('is_active', true)],
            $prefix.'currency' => ['nullable', 'string', Rule::in($currencies)],
            $prefix.'amount' => ['required', MoneyAmount::positive($amountCurrency)],
            $prefix.'reference' => ['nullable', 'string', 'max:100'],
            $prefix.'is_vcc' => $ota ? ['boolean'] : ['boolean', 'declined'],
        ];
    }
}
