<?php

namespace Database\Seeders;

use App\Models\CancellationPolicy;
use App\Models\Hotel;
use App\Models\RatePlan;
use App\Models\RateSeason;
use App\Models\RateSeasonPrice;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Tax;
use Illuminate\Database\Seeder;

/**
 * Sample rooms, rate plans, a season, taxes and cancellation policies for local development
 * (DatabaseSeeder calls it in the local environment, after DemoRoomTypesSeeder). Skipped when
 * the hotel already has rate plans. Prices suit TZS; other currencies get small amounts.
 */
class DemoRatesSeeder extends Seeder
{
    public function run(): void
    {
        $hotel = Hotel::query()->oldest('id')->first();

        if ($hotel === null || RatePlan::query()->withoutGlobalScopes()->where('hotel_id', $hotel->id)->exists()) {
            return;
        }

        $types = RoomType::query()->withoutGlobalScopes()->where('hotel_id', $hotel->id)->get()->keyBy('code');

        if (! $types->has('DBL')) {
            return;
        }

        $unit = $hotel->currency === 'TZS' ? 1000 : 1;
        $price = fn (int $amount): string => number_format($amount * $unit, 2, '.', '');

        $flexible = $this->create(new CancellationPolicy, $hotel, ['name' => 'Flexible', 'free_until_days_before' => 2, 'fee_type' => 'first_night', 'sort_order' => 1]);
        $nonRefundable = $this->create(new CancellationPolicy, $hotel, ['name' => 'Non-refundable', 'free_until_days_before' => null, 'fee_type' => 'percent', 'fee_percent' => '100', 'sort_order' => 2]);

        $rooms = ['DBL' => [101, 104], 'TWN' => [201, 204], 'FAM' => [301, 302]];

        foreach ($rooms as $code => [$first, $last]) {
            if (! $types->has($code)) {
                continue;
            }

            foreach (range($first, $last) as $index => $number) {
                $this->create(new Room, $hotel, ['room_type_id' => $types[$code]->id, 'number' => (string) $number, 'floor' => (string) intdiv($number, 100), 'sort_order' => $index]);
            }
        }

        $prices = ['DBL' => [150, 180], 'TWN' => [140, 170], 'FAM' => [220, 260]];
        $roomOnly = [];

        foreach ($prices as $code => [$base, $weekend]) {
            if (! $types->has($code)) {
                continue;
            }

            $roomOnly[$code] = $this->create(new RatePlan, $hotel, [
                'room_type_id' => $types[$code]->id, 'name' => 'Room only', 'code' => 'RO', 'meal_plan' => 'room_only',
                'cancellation_policy_id' => $flexible->id, 'base_price' => $price($base), 'weekend_price' => $price($weekend), 'sort_order' => 1,
            ]);
        }

        $this->create(new RatePlan, $hotel, [
            'room_type_id' => $types['DBL']->id, 'name' => 'Bed & breakfast', 'code' => 'BB', 'meal_plan' => 'breakfast',
            'cancellation_policy_id' => $flexible->id, 'parent_rate_plan_id' => $roomOnly['DBL']->id, 'base_price' => null,
            'derived_adjust_type' => 'amount', 'derived_adjust_value' => $price(20), 'sort_order' => 2,
        ]);
        $this->create(new RatePlan, $hotel, [
            'room_type_id' => $types['DBL']->id, 'name' => 'Non-refundable', 'code' => 'NR', 'meal_plan' => 'room_only',
            'cancellation_policy_id' => $nonRefundable->id, 'parent_rate_plan_id' => $roomOnly['DBL']->id, 'base_price' => null,
            'derived_adjust_type' => 'percent', 'derived_adjust_value' => '-10', 'sort_order' => 3,
        ]);

        $year = (int) now($hotel->timezone)->format('Y');
        $season = $this->create(new RateSeason, $hotel, ['name' => 'Festive season', 'first_night' => "{$year}-12-20", 'last_night' => ($year + 1).'-01-05']);

        foreach ($roomOnly as $code => $plan) {
            $this->create(new RateSeasonPrice, $hotel, ['rate_season_id' => $season->id, 'rate_plan_id' => $plan->id, 'price' => $price($prices[$code][1] + 30)]);
        }

        $this->create(new Tax, $hotel, ['name' => 'VAT', 'calculation' => 'percent', 'rate' => '18', 'is_inclusive' => true, 'applies_to_extras' => true, 'sort_order' => 1]);
        $this->create(new Tax, $hotel, ['name' => 'Tourism levy', 'calculation' => 'fixed', 'amount' => $hotel->currency === 'TZS' ? '1500.00' : '2.00', 'basis' => 'per_person_night', 'is_inclusive' => false, 'sort_order' => 2]);
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  TModel  $model
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    private function create(object $model, Hotel $hotel, array $attributes): object
    {
        $model->forceFill([...$attributes, 'hotel_id' => $hotel->id])->save();

        return $model;
    }
}
