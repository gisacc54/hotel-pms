<?php

namespace Database\Factories;

use App\Models\RatePlan;
use App\Models\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RatePlan>
 */
class RatePlanFactory extends Factory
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
            'name' => 'Rate '.fake()->unique()->numberBetween(1, 99999),
            'code' => strtoupper(fake()->unique()->bothify('R??##')),
            'meal_plan' => 'room_only',
            'cancellation_policy_id' => null,
            'pricing_mode' => 'per_room',
            'base_price' => '100000.00',
            'weekend_price' => null,
            'parent_rate_plan_id' => null,
            'derived_adjust_type' => null,
            'derived_adjust_value' => null,
            'inherits_restrictions' => true,
            'default_min_stay' => 1,
            'default_max_stay' => null,
            'default_closed_to_arrival' => false,
            'default_closed_to_departure' => false,
            'default_stop_sell' => false,
            'sell_on_channels' => true,
            'sort_order' => 0,
            'is_active' => true,
            'channex_rate_plan_id' => null,
        ];
    }

    /**
     * A plan priced from $parent, e.g. derivedFrom($roomOnly, 'percent', '-10') for Non-refundable.
     */
    public function derivedFrom(RatePlan $parent, string $type = 'percent', string $value = '-10'): static
    {
        return $this->state(fn (): array => [
            'room_type_id' => $parent->room_type_id,
            'hotel_id' => $parent->hotel_id,
            'pricing_mode' => $parent->pricing_mode,
            'base_price' => null,
            'weekend_price' => null,
            'parent_rate_plan_id' => $parent->id,
            'derived_adjust_type' => $type,
            'derived_adjust_value' => $value,
        ]);
    }
}
