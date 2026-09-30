<?php

namespace App\Http\Requests\Admin\Setup;

use App\Enums\PaymentMethodType;
use App\Enums\Permission;
use App\Models\PaymentMethod;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A payment method (FR-2.12), editable by admins: e.g. "M-Pesa" of type mobile money.
 */
class PaymentMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageHotelSettings);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->name) ? trim($this->name) : $this->name,
            'sort_order' => $this->sort_order ?? 0,
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $hotelId = app(CurrentHotel::class)->id();
        /** @var PaymentMethod|null $method */
        $method = $this->route('payment_method');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('payment_methods', 'name')->where('hotel_id', $hotelId)->when($method !== null, fn ($rule) => $rule->ignore($method))],
            'type' => ['required', Rule::enum(PaymentMethodType::class)],
            'sort_order' => ['required', 'integer', 'between:0,999'],
            'is_active' => ['boolean'],
        ];
    }
}
