<?php

namespace App\Http\Requests\Admin\Guests;

use App\Enums\DocumentType;
use App\Enums\Permission;
use App\Support\Intl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An identity document for a guest (FR-6.2): type, number, issuing country, expiry, verified.
 */
class GuestDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageBookings);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'number' => is_string($this->number) ? trim($this->number) : $this->number,
            'issuing_country' => is_string($this->issuing_country) && trim($this->issuing_country) !== '' ? strtoupper(trim($this->issuing_country)) : null,
            'expiry_date' => is_string($this->expiry_date) && trim($this->expiry_date) !== '' ? trim($this->expiry_date) : null,
            'verified' => $this->boolean('verified'),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(DocumentType::class)],
            'number' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9][A-Za-z0-9 \-\/]*$/'],
            'issuing_country' => ['nullable', Rule::in(array_keys(Intl::countries()))],
            'expiry_date' => ['nullable', 'date_format:Y-m-d'],
            'verified' => ['boolean'],
        ];
    }
}
