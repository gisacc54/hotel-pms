<?php

namespace App\Http\Requests\Admin\RoomTypes;

use App\Enums\Permission;
use App\Models\RatePlan;
use App\Models\RatePlanOccupancyOption;
use App\Models\RoomType;
use App\Support\Hotel\CurrentHotel;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Room type fields (FR-2.2). Code and name are unique per hotel (name case-insensitively: citext).
 * Occupancy limits follow Channex (1–18). The limits are also sent to the form as props.
 */
class RoomTypeRequest extends FormRequest
{
    /**
     * @var array<string, array{min: int, max: int}>
     */
    public const LIMITS = [
        'max_adults' => ['min' => 1, 'max' => 18],
        'max_children' => ['min' => 0, 'max' => 18],
        'max_infants' => ['min' => 0, 'max' => 18],
        'sort_order' => ['min' => 0, 'max' => 999],
    ];

    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageRoomTypes);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => is_string($this->code) ? Str::upper(trim($this->code)) : $this->code,
            'name' => is_string($this->name) ? trim($this->name) : $this->name,
            'max_infants' => $this->max_infants ?? 0,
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
        /** @var RoomType|null $roomType */
        $roomType = $this->route('room_type');
        $unique = fn (string $column) => Rule::unique('room_types', $column)
            ->where('hotel_id', $hotelId)
            ->when($roomType !== null, fn ($rule) => $rule->ignore($roomType));

        return [
            'name' => ['required', 'string', 'max:100', $unique('name')],
            'code' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/', $unique('code')],
            'description' => ['nullable', 'string', 'max:2000'],
            'max_adults' => [
                'required', 'integer', 'between:1,18',
                function (string $attribute, mixed $value, Closure $fail) use ($roomType): void {
                    $highest = $roomType === null ? null : RatePlanOccupancyOption::query()
                        ->whereIn('rate_plan_id', RatePlan::query()->where('room_type_id', $roomType->id)->select('id'))
                        ->max('adults');

                    if ($highest !== null && (int) $value < (int) $highest) {
                        $fail(__('room_types.errors.max_adults_below_options', ['adults' => $highest]));
                    }
                },
            ],
            'max_children' => ['required', 'integer', 'between:0,18'],
            'max_infants' => ['required', 'integer', 'between:0,18'],
            'bed_setup' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['required', 'integer', 'between:0,999'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => __('room_types.errors.code_format'),
        ];
    }
}
