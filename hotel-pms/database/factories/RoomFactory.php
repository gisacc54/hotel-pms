<?php

namespace Database\Factories;

use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    /**
     * room_type_id comes first: hotel_id is taken from the room type.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'room_type_id' => RoomType::factory(),
            'hotel_id' => fn (array $attributes) => RoomType::query()->withoutGlobalScopes()->whereKey($attributes['room_type_id'])->value('hotel_id'),
            'number' => (string) fake()->unique()->numberBetween(100, 99999),
            'floor' => null,
            'notes' => null,
            'sort_order' => 0,
            'is_active' => true,
            'housekeeping_status' => 'clean',
        ];
    }

    public function dirty(): static
    {
        return $this->state(fn (): array => ['housekeeping_status' => 'dirty']);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
