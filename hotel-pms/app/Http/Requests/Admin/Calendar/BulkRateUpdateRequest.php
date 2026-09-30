<?php

namespace App\Http\Requests\Admin\Calendar;

use App\Enums\BulkOperation;
use App\Enums\Permission;
use App\Enums\RateField;
use App\Rules\MoneyAmount;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A bulk update (FR-3.4): nights from … to on some weekdays, and one or more lines, each
 * changing one value for some rate plans ("all Fridays and Saturdays in December +20 %").
 * Admin and Manager (rates.manage).
 */
class BulkRateUpdateRequest extends FormRequest
{
    /**
     * @var array<string, list<string>> field => allowed operations
     */
    private const OPERATIONS = [
        'price' => ['set', 'increase_percent', 'decrease_percent', 'increase_amount', 'decrease_amount', 'clear'],
        'min_stay' => ['set', 'clear'],
        'max_stay' => ['set', 'clear'],
        'closed_to_arrival' => ['set', 'clear'],
        'closed_to_departure' => ['set', 'clear'],
        'stop_sell' => ['set', 'clear'],
    ];

    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageRates);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $hotel = app(CurrentHotel::class)->hotel();
        $rules = [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'weekdays' => ['required', 'array', 'min:1', 'max:7'],
            'weekdays.*' => ['integer', 'between:1,7', 'distinct'],
            'lines' => ['required', 'array', 'min:1', 'max:20'],
            'lines.*.rate_plan_ids' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.field' => ['required', Rule::enum(RateField::class)],
        ];

        foreach ((array) $this->input('lines', []) as $index => $line) {
            // Per line: the same plan may appear in several lines (one per value it changes).
            $rules["lines.{$index}.rate_plan_ids.*"] = ['integer', 'distinct', Rule::exists('rate_plans', 'id')->where('hotel_id', $hotel->id)];

            $field = RateField::tryFrom((string) ($line['field'] ?? ''));
            $operation = BulkOperation::tryFrom((string) ($line['operation'] ?? ''));
            $rules["lines.{$index}.operation"] = ['required', Rule::in(self::OPERATIONS[$field?->value] ?? [])];

            $rules["lines.{$index}.value"] = match (true) {
                $operation === BulkOperation::Clear || $operation === null => ['nullable'],
                $field === RateField::Price && in_array($operation, [BulkOperation::IncreasePercent, BulkOperation::DecreasePercent], true) => ['required', 'numeric', 'gt:0', $operation === BulkOperation::DecreasePercent ? 'lt:100' : 'max:1000', 'decimal:0,4'],
                $field === RateField::Price => ['required', MoneyAmount::positive($hotel->currency)],
                in_array($field, [RateField::MinStay, RateField::MaxStay], true) => ['required', 'integer', 'between:1,365'],
                default => ['required', 'boolean'],
            };
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['lines.*.operation.in' => __('rates.errors.operation')];
    }
}
