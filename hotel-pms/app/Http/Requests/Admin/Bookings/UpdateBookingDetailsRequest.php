<?php

namespace App\Http\Requests\Admin\Bookings;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The expected arrival time and the front desk's notes, on any booking (OTA bookings included).
 */
class UpdateBookingDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageBookings);
    }

    protected function prepareForValidation(): void
    {
        $trim = fn (mixed $value): mixed => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;

        $this->merge(['arrival_time' => $trim($this->arrival_time), 'notes' => $trim($this->notes)]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'arrival_time' => ['nullable', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
