<?php

namespace App\Http\Requests\Admin\Settings;

use App\Enums\Permission;
use App\Rules\DocumentNumberFormat;
use App\Support\Hotel\CurrentHotel;
use App\Support\Intl;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Hotel profile and settings (FR-2.1) plus the idle session timeout (FR-1.6) and the billing
 * settings (FR-2.13 second currency and its rate, FR-2.14 document numbering and footer, FR-7.10
 * receptionists' discount limit). Billing fields are optional in the request, so a client that
 * does not send them leaves them as they are.
 */
class UpdateHotelSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageHotelSettings);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'currency' => is_string($this->currency) ? strtoupper(trim($this->currency)) : $this->currency,
            'country_code' => is_string($this->country_code) && $this->country_code !== '' ? strtoupper(trim($this->country_code)) : null,
        ]);

        if ($this->has('second_currency')) {
            $second = is_string($this->second_currency) && trim($this->second_currency) !== '' ? strtoupper(trim($this->second_currency)) : null;

            $this->merge([
                'second_currency' => $second,
                'exchange_rate' => $second === null || ! is_scalar($this->exchange_rate) || trim((string) $this->exchange_rate) === '' ? null : trim((string) $this->exchange_rate),
            ]);
        }

        if (is_array($this->weekend_nights)) {
            $nights = array_map(fn (mixed $night): mixed => is_numeric($night) ? (int) $night : $night, $this->weekend_nights);
            sort($nights);

            $this->merge(['weekend_nights' => array_values($nights)]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $hotel = app(CurrentHotel::class)->hotel();

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state_region' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:32'],
            'country_code' => ['nullable', 'string', 'size:2', Rule::in(array_keys(Intl::countries()))],
            'website' => ['nullable', 'string', 'url', 'max:255'],
            'timezone' => ['required', 'string', 'timezone:all'],
            'currency' => [
                'required',
                'string',
                Rule::in(config('pms.currencies')),
                function (string $attribute, mixed $value, Closure $fail) use ($hotel): void {
                    if ($hotel->currencyIsLocked() && $value !== $hotel->currency) {
                        $fail(__('hotel.errors.currency_locked'));
                    }
                },
            ],
            'locale' => ['required', 'string', Rule::in(config('pms.format_locales'))],
            'check_in_time' => ['required', 'date_format:H:i'],
            'check_out_time' => ['required', 'date_format:H:i'],
            'tax_number' => ['nullable', 'string', 'max:64'],
            'weekend_nights' => ['sometimes', 'array', 'max:7'],
            'weekend_nights.*' => ['integer', 'between:1,7', 'distinct'],
            'session_timeout_minutes' => [
                'required',
                'integer',
                'between:'.config('pms.session_timeout.min').','.config('session.lifetime'),
            ],
            'second_currency' => ['sometimes', 'nullable', 'string', Rule::in(config('pms.currencies')), 'different:currency'],
            'exchange_rate' => [
                'sometimes',
                'nullable',
                'required_with:second_currency',
                'regex:/^\d{1,12}(\.\d{1,6})?$/',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && preg_match('/^0+(\.0+)?$/', $value) === 1) {
                        $fail(__('validation.exchange_rate_positive'));
                    }
                },
            ],
            'invoice_number_format' => ['sometimes', 'required', 'string', 'max:30', new DocumentNumberFormat],
            'receipt_number_format' => ['sometimes', 'required', 'string', 'max:30', new DocumentNumberFormat, 'different:invoice_number_format'],
            'credit_note_number_format' => ['sometimes', 'required', 'string', 'max:30', new DocumentNumberFormat, 'different:invoice_number_format', 'different:receipt_number_format'],
            'document_footer' => ['sometimes', 'nullable', 'string', 'max:500'],
            'discount_limit_percent' => ['sometimes', 'required', 'regex:/^\d{1,3}(\.\d{1,2})?$/', 'numeric', 'between:0,100'],
        ];
    }
}
