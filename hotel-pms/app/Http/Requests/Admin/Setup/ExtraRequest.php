<?php

namespace App\Http\Requests\Admin\Setup;

use App\Enums\ExtraPricingMode;
use App\Enums\Permission;
use App\Models\Extra;
use App\Rules\MoneyAmount;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An extra (FR-2.11): name, price (0 allowed, e.g. a free welcome drink) and how it is charged.
 */
class ExtraRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageRatePlans);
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
        $hotel = app(CurrentHotel::class)->hotel();
        /** @var Extra|null $extra */
        $extra = $this->route('extra');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('extras', 'name')->where('hotel_id', $hotel->id)->when($extra !== null, fn ($rule) => $rule->ignore($extra))],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', MoneyAmount::nonNegative($hotel->currency)],
            'pricing_mode' => ['required', Rule::enum(ExtraPricingMode::class)],
            'sort_order' => ['required', 'integer', 'between:0,999'],
            'is_active' => ['boolean'],
        ];
    }
}
