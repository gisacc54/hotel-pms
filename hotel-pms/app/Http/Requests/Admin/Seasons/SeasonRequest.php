<?php

namespace App\Http\Requests\Admin\Seasons;

use App\Enums\Permission;
use App\Models\RateSeason;
use App\Rules\MoneyAmount;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A season (FR-2.5): name, first and last night, and optional prices per rate plan with their
 * own prices (a blank price = the plan's normal prices apply in this season).
 */
class SeasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageRates);
    }

    protected function prepareForValidation(): void
    {
        $blank = fn (mixed $value): mixed => is_string($value) && trim($value) === '' ? null : (is_string($value) ? trim($value) : $value);

        $this->merge([
            'name' => is_string($this->name) ? trim($this->name) : $this->name,
            'is_active' => $this->boolean('is_active', true),
            'prices' => collect(is_array($this->prices) ? $this->prices : [])
                ->map(fn ($row): array => [
                    'rate_plan_id' => is_array($row) ? ($row['rate_plan_id'] ?? null) : null,
                    'price' => is_array($row) ? $blank($row['price'] ?? null) : null,
                    'weekend_price' => is_array($row) ? $blank($row['weekend_price'] ?? null) : null,
                ])
                ->filter(fn (array $row): bool => $row['price'] !== null || $row['weekend_price'] !== null)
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
        /** @var RateSeason|null $season */
        $season = $this->route('season');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('rate_seasons', 'name')->where('hotel_id', $hotel->id)->when($season !== null, fn ($rule) => $rule->ignore($season))],
            'first_night' => ['required', 'date_format:Y-m-d'],
            'last_night' => ['required', 'date_format:Y-m-d', 'after_or_equal:first_night', 'before:'.now()->addYears(3)->toDateString()],
            'is_active' => ['boolean'],
            'prices' => ['array', 'max:500'],
            'prices.*.rate_plan_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('rate_plans', 'id')->where('hotel_id', $hotel->id)->whereNull('parent_rate_plan_id'),
            ],
            'prices.*.price' => ['required', MoneyAmount::positive($hotel->currency)],
            'prices.*.weekend_price' => ['nullable', MoneyAmount::positive($hotel->currency)],
        ];
    }
}
