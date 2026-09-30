<?php

namespace App\Http\Requests\Admin\RatePlans;

use App\Enums\AdjustmentType;
use App\Enums\MealPlan;
use App\Enums\Permission;
use App\Enums\PricingMode;
use App\Models\RatePlan;
use App\Models\RoomType;
use App\Rules\AdjustmentValue;
use App\Rules\MoneyAmount;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Rate plan fields (FR-2.4–2.9). A plan either has its own prices (base, optional weekend price,
 * per room or per number of adults) or is derived from another plan of the same room type
 * (price_source = derived). The room type is chosen at creation and never changes.
 */
class RatePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageRatePlans);
    }

    protected function prepareForValidation(): void
    {
        $blankToNull = fn (mixed $value): mixed => is_string($value) && trim($value) === '' ? null : (is_string($value) ? trim($value) : $value);

        $this->merge([
            'name' => is_string($this->name) ? trim($this->name) : $this->name,
            'code' => is_string($this->code) ? Str::upper(trim($this->code)) : $this->code,
            'price_source' => $this->price_source ?? 'own',
            'pricing_mode' => $this->pricing_mode ?? PricingMode::PerRoom->value,
            'base_price' => $blankToNull($this->base_price),
            'weekend_price' => $blankToNull($this->weekend_price),
            'cancellation_policy_id' => $blankToNull($this->cancellation_policy_id),
            'default_max_stay' => $blankToNull($this->default_max_stay),
            'default_min_stay' => $this->default_min_stay ?? 1,
            'sort_order' => $this->sort_order ?? 0,
            'inherits_restrictions' => $this->boolean('inherits_restrictions', true),
            'default_closed_to_arrival' => $this->boolean('default_closed_to_arrival'),
            'default_closed_to_departure' => $this->boolean('default_closed_to_departure'),
            'default_stop_sell' => $this->boolean('default_stop_sell'),
            'sell_on_channels' => $this->boolean('sell_on_channels', true),
            'is_active' => $this->boolean('is_active', true),
            'occupancy_options' => collect(is_array($this->occupancy_options) ? $this->occupancy_options : [])
                ->map(fn ($option): array => [
                    'adults' => is_array($option) ? ($option['adults'] ?? null) : null,
                    'adjust_type' => is_array($option) ? $blankToNull($option['adjust_type'] ?? null) : null,
                    'adjust_value' => is_array($option) ? $blankToNull($option['adjust_value'] ?? null) : null,
                ])
                ->values()
                ->all(),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $hotel = app(CurrentHotel::class)->hotel();
        $currency = $hotel->currency;
        /** @var RatePlan|null $plan */
        $plan = $this->route('rate_plan');
        $roomTypeId = $plan?->room_type_id ?? (int) $this->input('room_type_id');
        $maxAdults = (int) (RoomType::query()->whereKey($roomTypeId)->value('max_adults') ?? 18);
        $own = $this->input('price_source') === 'own';
        $perOccupancy = $own && $this->input('pricing_mode') === PricingMode::PerOccupancy->value;
        $unique = fn (string $column) => Rule::unique('rate_plans', $column)
            ->where('hotel_id', $hotel->id)
            ->where('room_type_id', $roomTypeId)
            ->when($plan !== null, fn ($rule) => $rule->ignore($plan));

        $rules = [
            'room_type_id' => $plan !== null ? [] : ['required', 'integer', Rule::exists('room_types', 'id')->where('hotel_id', $hotel->id)],
            'name' => ['required', 'string', 'max:100', $unique('name')],
            'code' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/', $unique('code')],
            'meal_plan' => ['required', Rule::enum(MealPlan::class)],
            'cancellation_policy_id' => ['nullable', 'integer', Rule::exists('cancellation_policies', 'id')->where('hotel_id', $hotel->id)],
            'price_source' => ['required', Rule::in(['own', 'derived'])],
            'base_price' => $own ? ['required', MoneyAmount::positive($currency)] : [],
            'weekend_price' => $own ? ['nullable', MoneyAmount::positive($currency)] : [],
            'pricing_mode' => ['required', Rule::enum(PricingMode::class)],
            'primary_adults' => $perOccupancy ? ['required', 'integer', 'between:1,'.$maxAdults] : [],
            'occupancy_options' => ['array', 'max:18'],
            'parent_rate_plan_id' => $own ? [] : [
                'required', 'integer',
                Rule::exists('rate_plans', 'id')->where('hotel_id', $hotel->id)->where('room_type_id', $roomTypeId)->whereNull('parent_rate_plan_id')
                    ->when($plan !== null, fn ($rule) => $rule->whereNot('id', $plan->id)),
            ],
            'derived_adjust_type' => $own ? [] : ['required', Rule::enum(AdjustmentType::class)],
            'derived_adjust_value' => $own ? [] : ['required', new AdjustmentValue(AdjustmentType::tryFrom((string) $this->input('derived_adjust_type')), $currency)],
            'inherits_restrictions' => ['boolean'],
            'default_min_stay' => ['required', 'integer', 'between:1,365'],
            'default_max_stay' => ['nullable', 'integer', 'gte:default_min_stay', 'max:365'],
            'default_closed_to_arrival' => ['boolean'],
            'default_closed_to_departure' => ['boolean'],
            'default_stop_sell' => ['boolean'],
            'sell_on_channels' => ['boolean'],
            'is_active' => ['boolean'],
            'sort_order' => ['required', 'integer', 'between:0,999'],
        ];

        if ($perOccupancy) {
            foreach ($this->input('occupancy_options', []) as $index => $option) {
                $rules["occupancy_options.{$index}.adults"] = ['required', 'integer', 'between:1,'.$maxAdults, 'distinct'];
                $rules["occupancy_options.{$index}.adjust_type"] = ['nullable', Rule::enum(AdjustmentType::class)];
                $rules["occupancy_options.{$index}.adjust_value"] = [
                    'nullable', 'required_with:occupancy_options.'.$index.'.adjust_type',
                    new AdjustmentValue(AdjustmentType::tryFrom((string) ($option['adjust_type'] ?? '')), $currency),
                ];
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => __('room_types.errors.code_format'),
            'parent_rate_plan_id.exists' => __('rate_plans.errors.parent'),
        ];
    }
}
