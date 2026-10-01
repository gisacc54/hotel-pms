<?php

namespace App\Http\Requests\Admin\Guests;

use App\Enums\DocumentType;
use App\Enums\Permission;
use App\Support\Intl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Guest profile fields (FR-6.1) and, when creating, an optional first ID document (FR-6.2).
 */
class GuestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageBookings);
    }

    protected function prepareForValidation(): void
    {
        $trim = fn (mixed $value): mixed => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
        $upper = fn (mixed $value): mixed => is_string($value) && trim($value) !== '' ? strtoupper(trim($value)) : null;

        $this->merge([
            'first_name' => $trim($this->first_name),
            'last_name' => $trim($this->last_name),
            'email' => $trim($this->email),
            'phone' => $trim($this->phone),
            'nationality' => $upper($this->nationality),
            'country_code' => $upper($this->country_code),
            'address' => $trim($this->address),
            'city' => $trim($this->city),
            'date_of_birth' => $trim($this->date_of_birth),
        ]);

        if (is_array($this->document)) {
            $number = $trim($this->document['number'] ?? null);

            $this->merge(['document' => $number === null ? null : [
                ...$this->document,
                'number' => $number,
                'issuing_country' => $upper($this->document['issuing_country'] ?? null),
                'expiry_date' => $trim($this->document['expiry_date'] ?? null),
            ]]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $countries = array_keys(Intl::countries());

        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 ()\-.]{6,}$/'],
            'nationality' => ['nullable', Rule::in($countries)],
            'country_code' => ['nullable', Rule::in($countries)],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'document' => ['nullable', 'array'],
            'document.type' => ['required_with:document', Rule::enum(DocumentType::class)],
            'document.number' => ['required_with:document', 'string', 'max:50', 'regex:/^[A-Za-z0-9][A-Za-z0-9 \-\/]*$/'],
            'document.issuing_country' => ['nullable', Rule::in($countries)],
            'document.expiry_date' => ['nullable', 'date_format:Y-m-d'],
            'document.verified' => ['boolean'],
        ];
    }
}
