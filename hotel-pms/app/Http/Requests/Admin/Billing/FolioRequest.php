<?php

namespace App\Http\Requests\Admin\Billing;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Who a bill is for (FR-7.12): a name, whether it is a company, and its tax number, address and
 * email for the invoice.
 */
class FolioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageBookings);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['bill_to_company' => $this->boolean('bill_to_company')]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'bill_to_name' => ['required', 'string', 'max:255'],
            'bill_to_company' => ['boolean'],
            'bill_to_tax_number' => ['nullable', 'string', 'max:64'],
            'bill_to_address' => ['nullable', 'string', 'max:500'],
            'bill_to_email' => ['nullable', 'string', 'email:rfc', 'max:255'],
        ];
    }
}
