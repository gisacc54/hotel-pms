<?php

namespace App\Http\Requests\Admin\Bookings;

use App\Enums\BookingSource;
use App\Enums\Permission;
use App\Support\Hotel\CurrentHotel;
use App\Support\Intl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A direct booking (FR-4.1): the front desk's source, an existing or new guest, one or more rooms
 * (FR-4.13), an expected arrival time and notes. Prices are never posted: the server prices it.
 */
class StoreBookingRequest extends FormRequest
{
    use ValidatesBookingRooms;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageBookings);
    }

    protected function prepareForValidation(): void
    {
        $trim = fn (mixed $value): mixed => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;

        $this->merge([
            'guest_id' => $trim($this->guest_id),
            'arrival_time' => $trim($this->arrival_time),
            'notes' => $trim($this->notes),
            'send_confirmation' => $this->boolean('send_confirmation'),
        ]);

        if (is_array($this->guest)) {
            $this->merge(['guest' => [
                'first_name' => $trim($this->guest['first_name'] ?? null),
                'last_name' => $trim($this->guest['last_name'] ?? null),
                'email' => $trim($this->guest['email'] ?? null),
                'phone' => $trim($this->guest['phone'] ?? null),
                'nationality' => is_string($this->guest['nationality'] ?? null) && trim($this->guest['nationality']) !== '' ? strtoupper(trim($this->guest['nationality'])) : null,
            ]]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $hotelId = app(CurrentHotel::class)->id();
        $direct = array_values(array_filter(BookingSource::values(), fn (string $source): bool => $source !== BookingSource::Ota->value));

        return [
            'source' => ['required', Rule::in($direct)],
            'guest_id' => ['nullable', 'integer', 'required_without:guest', Rule::exists('guests', 'id')->where('hotel_id', $hotelId)->whereNull('merged_into_guest_id')],
            'guest' => ['nullable', 'array', 'required_without:guest_id'],
            'guest.first_name' => ['required_without:guest_id', 'nullable', 'string', 'max:100'],
            'guest.last_name' => ['required_without:guest_id', 'nullable', 'string', 'max:100'],
            'guest.email' => ['nullable', 'string', 'email:rfc', 'max:255'],
            'guest.phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 ()\-.]{6,}$/'],
            'guest.nationality' => ['nullable', Rule::in(array_keys(Intl::countries()))],
            ...$this->roomRules(),
            'arrival_time' => ['nullable', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'send_confirmation' => ['boolean'],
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
