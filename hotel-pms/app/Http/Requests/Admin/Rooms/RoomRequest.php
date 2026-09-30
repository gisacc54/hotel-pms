<?php

namespace App\Http\Requests\Admin\Rooms;

use App\Enums\Permission;
use App\Models\Room;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One room's fields (FR-2.3). The number is unique per hotel, case-insensitively (citext); the
 * room type must be one of this hotel's.
 */
class RoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageRooms);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'number' => is_string($this->number) ? trim($this->number) : $this->number,
            'floor' => is_string($this->floor) ? (trim($this->floor) ?: null) : $this->floor,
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
        /** @var Room|null $room */
        $room = $this->route('room');

        return [
            'room_type_id' => ['required', 'integer', Rule::exists('room_types', 'id')->where('hotel_id', $hotelId)],
            'number' => [
                'required', 'string', 'max:20', 'regex:/^[\pL\pN][\pL\pN\-\/ ]*$/u',
                Rule::unique('rooms', 'number')->where('hotel_id', $hotelId)->when($room !== null, fn ($rule) => $rule->ignore($room)),
            ],
            'floor' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['required', 'integer', 'between:0,9999'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['number.regex' => __('rooms.errors.number_format')];
    }
}
