<?php

namespace App\Http\Requests\Admin\CancellationPolicies;

use App\Enums\CancellationFeeType;
use App\Enums\Permission;
use App\Models\CancellationPolicy;
use App\Rules\MoneyAmount;
use App\Rules\Percentage;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cancellation policy fields (FR-2.9): free until N days before arrival (or non-refundable),
 * then the first night, a percentage of the stay or a fixed amount.
 */
class CancellationPolicyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageRatePlans);
    }

    protected function prepareForValidation(): void
    {
        $refundable = $this->boolean('refundable', true);

        $this->merge([
            'name' => is_string($this->name) ? trim($this->name) : $this->name,
            'refundable' => $refundable,
            'free_until_days_before' => $refundable ? $this->free_until_days_before : null,
            'fee_percent' => $this->fee_type === CancellationFeeType::Percent->value ? $this->fee_percent : null,
            'fee_amount' => $this->fee_type === CancellationFeeType::Fixed->value ? $this->fee_amount : null,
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
        /** @var CancellationPolicy|null $policy */
        $policy = $this->route('cancellation_policy');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('cancellation_policies', 'name')->where('hotel_id', $hotel->id)->when($policy !== null, fn ($rule) => $rule->ignore($policy))],
            'description' => ['nullable', 'string', 'max:2000'],
            'refundable' => ['boolean'],
            'free_until_days_before' => $this->boolean('refundable') ? ['required', 'integer', 'between:0,365'] : ['nullable'],
            'fee_type' => ['required', Rule::enum(CancellationFeeType::class)],
            'fee_percent' => $this->fee_type === CancellationFeeType::Percent->value ? ['required', new Percentage] : ['nullable'],
            'fee_amount' => $this->fee_type === CancellationFeeType::Fixed->value ? ['required', MoneyAmount::positive($hotel->currency)] : ['nullable'],
            'sort_order' => ['required', 'integer', 'between:0,999'],
            'is_active' => ['boolean'],
        ];
    }
}
