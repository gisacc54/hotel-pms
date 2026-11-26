<?php

namespace App\Http\Requests\Admin\Bookings;

use App\Enums\DocumentType;
use App\Enums\Permission;
use App\Http\Requests\Admin\Billing\StorePaymentRequest;
use App\Models\Booking;
use App\Support\Hotel\CurrentHotel;
use App\Support\Intl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Check-in (FR-5.2, FR-5.3): the guest's confirmed details, a new ID document or an existing one
 * to verify, the room for each booked room (booking room id => room id), for a room that is not
 * clean the manager's override, and optionally the deposit taken (payments.record).
 */
class CheckInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::CheckInOut)
            && ($this->input('deposit') === null || $this->user()->can(Permission::RecordPayments));
    }

    protected function prepareForValidation(): void
    {
        $trim = fn (mixed $value): mixed => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
        $upper = fn (mixed $value): mixed => is_string($value) && trim($value) !== '' ? strtoupper(trim($value)) : null;
        $guest = is_array($this->guest) ? $this->guest : [];
        $document = is_array($this->document) ? $this->document : null;
        $deposit = is_array($this->deposit) ? $this->deposit : null;

        $this->merge([
            'guest' => [
                'first_name' => $trim($guest['first_name'] ?? null),
                'last_name' => $trim($guest['last_name'] ?? null),
                'email' => $trim($guest['email'] ?? null),
                'phone' => $trim($guest['phone'] ?? null),
                'nationality' => $upper($guest['nationality'] ?? null),
                'country_code' => $upper($guest['country_code'] ?? null),
                'address' => $trim($guest['address'] ?? null),
                'city' => $trim($guest['city'] ?? null),
                'date_of_birth' => $trim($guest['date_of_birth'] ?? null),
            ],
            'document' => $document === null || $trim($document['number'] ?? null) === null ? null : [
                'type' => $document['type'] ?? null,
                'number' => $trim($document['number']),
                'issuing_country' => $upper($document['issuing_country'] ?? null),
                'expiry_date' => $trim($document['expiry_date'] ?? null),
                'verified' => filter_var($document['verified'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ],
            'verify_document_id' => $trim($this->verify_document_id),
            'rooms' => is_array($this->rooms) ? array_filter($this->rooms, fn (mixed $room): bool => $room !== null && $room !== '') : [],
            'override' => $this->boolean('override'),
            'deposit' => $deposit === null || $trim($deposit['amount'] ?? null) === null ? null : [
                'payment_method_id' => $deposit['payment_method_id'] ?? null,
                'amount' => $trim($deposit['amount']),
                'currency' => $upper($deposit['currency'] ?? null),
                'reference' => $trim($deposit['reference'] ?? null),
                'is_vcc' => filter_var($deposit['is_vcc'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ],
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var Booking $booking */
        $booking = $this->route('booking');
        $hotelId = app(CurrentHotel::class)->id();
        $countries = array_keys(Intl::countries());

        return [
            'guest' => ['required', 'array'],
            'guest.first_name' => ['required', 'string', 'max:100'],
            'guest.last_name' => ['required', 'string', 'max:100'],
            'guest.email' => ['nullable', 'string', 'email:rfc', 'max:255'],
            'guest.phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 ()\-.]{6,}$/'],
            'guest.nationality' => ['nullable', Rule::in($countries)],
            'guest.country_code' => ['nullable', Rule::in($countries)],
            'guest.address' => ['nullable', 'string', 'max:255'],
            'guest.city' => ['nullable', 'string', 'max:100'],
            'guest.date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'document' => ['nullable', 'array'],
            'document.type' => ['required_with:document', Rule::enum(DocumentType::class)],
            'document.number' => ['required_with:document', 'string', 'max:50', 'regex:/^[A-Za-z0-9][A-Za-z0-9 \-\/]*$/'],
            'document.issuing_country' => ['nullable', Rule::in($countries)],
            'document.expiry_date' => ['nullable', 'date_format:Y-m-d'],
            'document.verified' => ['boolean'],
            'verify_document_id' => ['nullable', 'integer', Rule::exists('guest_documents', 'id')->where('hotel_id', $hotelId)->where('guest_id', $booking->guest_id)],
            'rooms' => ['array'],
            'rooms.*' => ['integer', Rule::exists('rooms', 'id')->where('hotel_id', $hotelId)->where('is_active', true)],
            'override' => ['boolean'],
            'deposit' => ['nullable', 'array'],
            ...($this->input('deposit') === null ? [] : StorePaymentRequest::paymentRules($this->input('deposit.currency'), $booking->isOta(), 'deposit.')),
        ];
    }
}
