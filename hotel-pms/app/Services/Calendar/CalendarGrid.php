<?php

namespace App\Services\Calendar;

use App\Models\RatePlan;
use App\Models\RoomType;
use App\Services\Inventory\AvailabilityService;
use App\Services\Pricing\TaxCalculator;
use App\Services\Pricing\TaxRules;
use App\Services\Rates\RateResolver;
use App\Services\Rates\ResolvedRate;
use App\Support\Hotel\CurrentHotel;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;

/**
 * The availability and rates calendar for a window of nights (FR-3.1): per active room type the
 * rooms available, blocked and sold; per active rate plan the price, the price with tax (one
 * night at the plan's main occupancy) and the restrictions. Values are arrays aligned with
 * `dates`, so a 31-day window of 10 room types stays small.
 */
final class CalendarGrid
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly RateResolver $resolver,
        private readonly TaxCalculator $taxes,
        private readonly TaxRules $taxRules,
        private readonly CurrentHotel $currentHotel,
    ) {}

    /**
     * @return array{dates: list<array{date: string, weekday: int, weekend: bool}>, types: list<array<string, mixed>>}
     */
    public function build(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $weekend = $this->currentHotel->hotel()->weekendNights();
        $nights = array_map(fn ($day): string => $day->toDateString(), iterator_to_array(CarbonPeriod::create($from, $to)));

        $types = RoomType::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'code', 'max_adults']);
        $plans = RatePlan::query()->where('is_active', true)->whereIn('room_type_id', $types->modelKeys())
            ->orderBy('sort_order')->orderBy('name')->get()->groupBy('room_type_id');

        $availability = $this->availability->forRange($from, $to, $types->modelKeys());
        $rates = $this->resolver->resolve($plans->flatten(), $from, $to);
        $rules = $this->taxRules->forRooms();
        $withTax = [];

        $priceWithTax = function (ResolvedRate $rate) use ($rules, &$withTax): string {
            $key = $rate->price->toDecimal().'|'.$rate->primaryAdults;

            return $withTax[$key] ??= $this->taxes->forLine($rate->price, $rules, $rate->primaryAdults)->total()->toDecimal();
        };

        return [
            'dates' => array_map(fn (string $night): array => [
                'date' => $night,
                'weekday' => CarbonImmutable::createFromFormat('!Y-m-d', $night)->dayOfWeekIso,
                'weekend' => in_array(CarbonImmutable::createFromFormat('!Y-m-d', $night)->dayOfWeekIso, $weekend, true),
            ], $nights),
            'types' => $types->map(function (RoomType $type) use ($nights, $availability, $plans, $rates, $priceWithTax): array {
                $cells = array_map(fn (string $night): array => $availability[$type->id][$night], $nights);

                return [
                    'id' => $type->id,
                    'name' => $type->name,
                    'code' => $type->code,
                    'capacity' => $cells[0]['capacity'] ?? 0,
                    'available' => array_column($cells, 'available'),
                    'blocked' => array_column($cells, 'blocked'),
                    'booked' => array_column($cells, 'booked'),
                    'plans' => $plans->get($type->id, collect())->map(function (RatePlan $plan) use ($nights, $rates, $priceWithTax): array {
                        $row = array_map(fn (string $night): ResolvedRate => $rates[$plan->id][$night], $nights);

                        return [
                            'id' => $plan->id,
                            'name' => $plan->name,
                            'code' => $plan->code,
                            'meal_plan' => $plan->meal_plan->value,
                            'is_derived' => $plan->isDerived(),
                            'parent_id' => $plan->parent_rate_plan_id,
                            'primary_adults' => $row[0]->primaryAdults ?? null,
                            'price' => array_map(fn (ResolvedRate $rate): string => $rate->price->toDecimal(), $row),
                            'price_with_tax' => array_map($priceWithTax, $row),
                            'min_stay' => array_map(fn (ResolvedRate $rate): int => $rate->minStay, $row),
                            'max_stay' => array_map(fn (ResolvedRate $rate): ?int => $rate->maxStay, $row),
                            'closed_to_arrival' => array_map(fn (ResolvedRate $rate): bool => $rate->closedToArrival, $row),
                            'closed_to_departure' => array_map(fn (ResolvedRate $rate): bool => $rate->closedToDeparture, $row),
                            'stop_sell' => array_map(fn (ResolvedRate $rate): bool => $rate->stopSell, $row),
                            'overridden' => array_map(fn (ResolvedRate $rate): array => $rate->overridden, $row),
                        ];
                    })->values()->all(),
                ];
            })->values()->all(),
        ];
    }
}
