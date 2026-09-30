<?php

namespace App\Http\Requests\Admin\Setup;

use App\Enums\Permission;
use App\Enums\TaxBasis;
use App\Enums\TaxCalculation;
use App\Models\Tax;
use App\Rules\MoneyAmount;
use App\Rules\Percentage;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A tax or levy (FR-2.10): a percentage, or a fixed amount per night, stay or person; included
 * in the price or added on top; for rooms and/or extras (extras: percentages only). Admin only.
 */
class TaxRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageTaxes);
    }

    protected function prepareForValidation(): void
    {
        $percent = $this->calculation === TaxCalculation::Percent->value;

        $this->merge([
            'name' => is_string($this->name) ? trim($this->name) : $this->name,
            'rate' => $percent ? $this->rate : null,
            'amount' => $percent ? null : $this->amount,
            'basis' => $percent ? null : $this->basis,
            'is_inclusive' => $this->boolean('is_inclusive'),
            'applies_to_rooms' => $this->boolean('applies_to_rooms', true),
            'applies_to_extras' => $percent && $this->boolean('applies_to_extras'),
            'sort_order' => $this->sort_order ?? 0,
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $hotel = app(CurrentHotel::class)->hotel();
        /** @var Tax|null $tax */
        $tax = $this->route('tax');
        $percent = $this->calculation === TaxCalculation::Percent->value;

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('taxes', 'name')->where('hotel_id', $hotel->id)->when($tax !== null, fn ($rule) => $rule->ignore($tax))],
            'calculation' => ['required', Rule::enum(TaxCalculation::class)],
            'rate' => $percent ? ['required', new Percentage] : ['nullable'],
            'amount' => $percent ? ['nullable'] : ['required', MoneyAmount::positive($hotel->currency)],
            'basis' => $percent ? ['nullable'] : ['required', Rule::enum(TaxBasis::class)],
            'is_inclusive' => ['boolean'],
            'applies_to_rooms' => ['boolean', 'accepted_if:applies_to_extras,false'],
            'applies_to_extras' => ['boolean'],
            'sort_order' => ['required', 'integer', 'between:0,999'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['applies_to_rooms.accepted_if' => __('taxes.errors.applies_nowhere')];
    }
}
