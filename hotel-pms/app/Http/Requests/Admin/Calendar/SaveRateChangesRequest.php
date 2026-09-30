<?php

namespace App\Http\Requests\Admin\Calendar;

use App\Enums\Permission;
use App\Enums\RateField;
use App\Rules\MoneyAmount;
use App\Services\Rates\RateEditor;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The calendar's staged edits (FR-3.3): [{rate_plan_id, date, field, value}], a null value
 * meaning "back to the plan's rules". Admin and Manager (rates.manage).
 */
class SaveRateChangesRequest extends FormRequest
{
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
            'changes' => ['required', 'array', 'min:1', 'max:'.RateEditor::MAX_CELLS],
            'changes.*.rate_plan_id' => ['required', 'integer', Rule::exists('rate_plans', 'id')->where('hotel_id', $hotel->id)],
            'changes.*.date' => ['required', 'date_format:Y-m-d'],
            'changes.*.field' => ['required', Rule::enum(RateField::class)],
        ];

        foreach ((array) $this->input('changes', []) as $index => $change) {
            $rules["changes.{$index}.value"] = match (RateField::tryFrom((string) ($change['field'] ?? ''))) {
                RateField::Price => ['nullable', MoneyAmount::positive($hotel->currency)],
                RateField::MinStay, RateField::MaxStay => ['nullable', 'integer', 'between:1,365'],
                default => ['nullable', 'boolean'],
            };
        }

        return $rules;
    }
}
