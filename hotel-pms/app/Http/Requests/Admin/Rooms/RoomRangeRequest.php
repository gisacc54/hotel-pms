<?php

namespace App\Http\Requests\Admin\Rooms;

use App\Enums\Permission;
use App\Services\Inventory\RoomService;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add several rooms at once, numbered first…last with an optional prefix (e.g. 101–120 or
 * A-1–A-12), all of one room type (FR-2.3; the PRD §7.2 set-up in under an hour).
 */
class RoomRangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageRooms);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'prefix' => is_string($this->prefix) ? trim($this->prefix) : '',
            'floor' => is_string($this->floor) ? (trim($this->floor) ?: null) : $this->floor,
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $hotelId = app(CurrentHotel::class)->id();

        return [
            'room_type_id' => ['required', 'integer', Rule::exists('room_types', 'id')->where('hotel_id', $hotelId)],
            'prefix' => ['nullable', 'string', 'max:10', 'regex:/^[\pL\pN\-\/ ]*$/u'],
            'first_number' => ['required', 'integer', 'between:0,99999'],
            'last_number' => ['required', 'integer', 'between:0,99999', 'gte:first_number', 'lte:'.((int) $this->input('first_number') + RoomService::MAX_RANGE - 1)],
            'floor' => ['nullable', 'string', 'max:20'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'last_number.gte' => __('rooms.errors.range_order'),
            'last_number.lte' => __('rooms.errors.range_too_long', ['max' => RoomService::MAX_RANGE]),
            'prefix.regex' => __('rooms.errors.number_format'),
        ];
    }
}
