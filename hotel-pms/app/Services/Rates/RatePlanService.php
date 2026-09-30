<?php

namespace App\Services\Rates;

use App\Enums\PricingMode;
use App\Events\RatePlanChanged;
use App\Events\RatesChanged;
use App\Models\RatePlan;
use App\Models\RatePlanOccupancyOption;
use App\Models\RoomType;
use App\Support\Activity\ActivityLogger;
use App\Support\Hotel\CurrentHotel;
use App\Support\Hotel\HotelClock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rate plans (FR-2.4–2.9). Writes run in one transaction: the plan (logged by LogsActivity), its
 * occupancy options (logged as "rate_plan.occupancy_updated"), a check that every price it and
 * its derived plans produce over the horizon stays above zero (Channex refuses 0), and the
 * RatePlanChanged / RatesChanged events for the Channex sync (M5).
 */
final class RatePlanService
{
    /**
     * @var list<string>
     */
    private const FIELDS = [
        'name', 'code', 'meal_plan', 'cancellation_policy_id', 'default_min_stay', 'default_max_stay',
        'default_closed_to_arrival', 'default_closed_to_departure', 'default_stop_sell', 'sell_on_channels', 'sort_order', 'is_active',
    ];

    /**
     * Changes to these re-price or re-restrict the plan (and its derived plans) on every night.
     *
     * @var list<string>
     */
    private const RATE_FIELDS = [
        'base_price', 'weekend_price', 'parent_rate_plan_id', 'derived_adjust_type', 'derived_adjust_value', 'inherits_restrictions',
        'pricing_mode', 'default_min_stay', 'default_max_stay', 'default_closed_to_arrival', 'default_closed_to_departure',
        'default_stop_sell', 'sell_on_channels', 'is_active',
    ];

    public function __construct(
        private readonly RateResolver $resolver,
        private readonly HotelClock $clock,
        private readonly CurrentHotel $currentHotel,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated RatePlanRequest data
     *
     * @throws ValidationException
     */
    public function create(array $data): RatePlan
    {
        return $this->guardUniqueness(fn (): RatePlan => DB::transaction(function () use ($data): RatePlan {
            $plan = new RatePlan;
            $plan->forceFill(['room_type_id' => (int) $data['room_type_id']]);
            $plan->fill(Arr::only($data, self::FIELDS));
            $this->fillPricing($plan, $data);
            $plan->save();

            $this->syncOccupancy($plan, $data);
            $this->assertPricesPositive($plan);

            RatePlanChanged::dispatch($plan, 'created');
            $this->ratesChanged($plan, 'rate_plan_created');

            return $plan;
        }));
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(RatePlan $plan, array $data): RatePlan
    {
        return $this->guardUniqueness(fn (): RatePlan => DB::transaction(function () use ($plan, $data): RatePlan {
            $plan->fill(Arr::only($data, self::FIELDS));
            $this->fillPricing($plan, $data);
            $plan->save();
            $changed = array_values(array_diff(array_keys($plan->getChanges()), ['updated_at']));

            if (in_array('pricing_mode', $changed, true)) {
                $plan->children()->get()->each(fn (RatePlan $child) => $child->update(['pricing_mode' => $plan->pricing_mode]));
            }

            $occupancyChanged = $this->syncOccupancy($plan, $data);
            $this->assertPricesPositive($plan);

            if ($changed !== [] || $occupancyChanged) {
                RatePlanChanged::dispatch($plan, 'updated', $occupancyChanged ? [...$changed, 'occupancy_options'] : $changed);
            }

            if ($occupancyChanged || array_intersect($changed, self::RATE_FIELDS) !== []) {
                $this->ratesChanged($plan, 'rate_plan_updated');
            }

            return $plan;
        }));
    }

    /**
     * Why the plan cannot be deleted (a Channex mapping or derived plans; bookings from M3).
     */
    public function deleteBlockedReason(RatePlan $plan): ?string
    {
        return match (true) {
            $plan->isMappedToChannex() => __('rate_plans.errors.mapped'),
            $plan->children()->exists() => __('rate_plans.errors.has_derived'),
            default => null,
        };
    }

    public function delete(RatePlan $plan): void
    {
        DB::transaction(function () use ($plan): void {
            $plan->delete();

            RatePlanChanged::dispatch($plan, 'deleted');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function fillPricing(RatePlan $plan, array $data): void
    {
        if ($data['price_source'] === 'derived') {
            if ($plan->exists && $plan->children()->exists()) {
                throw ValidationException::withMessages(['price_source' => __('rate_plans.errors.parent_cannot_be_derived')]);
            }

            $parent = RatePlan::query()->whereKey((int) $data['parent_rate_plan_id'])->firstOrFail();

            $plan->forceFill([
                'parent_rate_plan_id' => $parent->id,
                'derived_adjust_type' => $data['derived_adjust_type'],
                'derived_adjust_value' => $data['derived_adjust_value'],
                'inherits_restrictions' => (bool) $data['inherits_restrictions'],
                'pricing_mode' => $parent->pricing_mode,
                'base_price' => null,
                'weekend_price' => null,
            ]);

            return;
        }

        $plan->forceFill([
            'parent_rate_plan_id' => null,
            'derived_adjust_type' => null,
            'derived_adjust_value' => null,
            'inherits_restrictions' => true,
            'pricing_mode' => $data['pricing_mode'],
            'base_price' => $data['base_price'],
            'weekend_price' => $data['weekend_price'] ?? null,
        ]);
    }

    /**
     * Per-occupancy plans with their own prices get one option per number of adults (1 … the room
     * type's maximum): the primary one sells at the plan's price, the others at ± an adjustment
     * (none = the same price). Other plans have no options.
     *
     * @param  array<string, mixed>  $data
     * @return bool whether the options changed
     */
    private function syncOccupancy(RatePlan $plan, array $data): bool
    {
        $before = $this->occupancySnapshot($plan);
        $wanted = [];

        if (! $plan->isDerived() && $plan->pricing_mode === PricingMode::PerOccupancy) {
            $maxAdults = (int) RoomType::query()->whereKey($plan->room_type_id)->value('max_adults');
            $primary = (int) $data['primary_adults'];
            $given = collect($data['occupancy_options'] ?? [])->keyBy(fn (array $option): int => (int) $option['adults']);

            foreach (range(1, $maxAdults) as $adults) {
                $option = $given->get($adults);
                $isPrimary = $adults === $primary;
                $wanted[$adults] = [
                    'is_primary' => $isPrimary,
                    'adjust_type' => $isPrimary || ($option['adjust_value'] ?? null) === null ? null : $option['adjust_type'],
                    'adjust_value' => $isPrimary || ($option['adjust_type'] ?? null) === null ? null : $option['adjust_value'],
                ];
            }
        }

        RatePlanOccupancyOption::query()->where('rate_plan_id', $plan->id)->whereNotIn('adults', array_keys($wanted))->delete();

        $existing = RatePlanOccupancyOption::query()->where('rate_plan_id', $plan->id)->get()->keyBy('adults');

        foreach ($wanted as $adults => $values) {
            $option = $existing->get($adults) ?? new RatePlanOccupancyOption;
            $option->forceFill(['rate_plan_id' => $plan->id, 'adults' => $adults, ...$values, 'is_primary' => false])->save();
        }

        // The primary flag is set last: a partial unique index allows one primary per plan.
        foreach ($wanted as $adults => $values) {
            if ($values['is_primary']) {
                RatePlanOccupancyOption::query()->where('rate_plan_id', $plan->id)->where('adults', $adults)->update(['is_primary' => true]);
            }
        }

        $after = $this->occupancySnapshot($plan);

        if ($before === $after) {
            return false;
        }

        if ($plan->wasRecentlyCreated === false || $after !== []) {
            $this->activity->log('rate_plan.occupancy_updated', $plan, $before === [] ? null : $before, $after === [] ? null : $after);
        }

        return true;
    }

    /**
     * @return array<string, string> "adults_2" => "primary" | "percent:-10.0000" | "amount:-5000.0000" | "same"
     */
    private function occupancySnapshot(RatePlan $plan): array
    {
        return RatePlanOccupancyOption::query()->where('rate_plan_id', $plan->id)->orderBy('adults')->get()
            ->mapWithKeys(fn (RatePlanOccupancyOption $option): array => ['adults_'.$option->adults => match (true) {
                $option->is_primary => 'primary',
                $option->adjust_type === null => 'same',
                default => $option->adjust_type->value.':'.$option->adjust_value,
            }])
            ->all();
    }

    /**
     * Every price the plan and its derived plans produce from today to the end of the horizon
     * must stay above zero (Channex refuses rates ≤ 0).
     *
     * @throws ValidationException
     */
    private function assertPricesPositive(RatePlan $plan): void
    {
        $ids = [$plan->id, ...RatePlan::query()->where('parent_rate_plan_id', $plan->id)->pluck('id')->all()];
        $grid = $this->resolver->resolve($ids, $this->clock->today(), $this->clock->horizonEnd());

        foreach ($grid as $nights) {
            foreach ($nights as $night => $rate) {
                foreach ([$rate->price, ...array_values($rate->occupancyPrices)] as $price) {
                    if (! $price->isPositive()) {
                        $field = $plan->isDerived() ? 'derived_adjust_value' : ($rate->occupancyPrices !== [] ? 'occupancy_options' : 'base_price');

                        throw ValidationException::withMessages([$field => __('rate_plans.errors.price_not_positive', ['night' => $night])]);
                    }
                }
            }
        }
    }

    private function ratesChanged(RatePlan $plan, string $reason): void
    {
        $ids = [$plan->id, ...RatePlan::query()->where('parent_rate_plan_id', $plan->id)->pluck('id')->all()];
        sort($ids);

        RatesChanged::dispatch($this->currentHotel->id(), $ids, $this->clock->today()->toDateString(), $this->clock->horizonEnd()->toDateString(), $reason);
    }

    /**
     * @template TResult
     *
     * @param  callable(): TResult  $write
     * @return TResult
     */
    private function guardUniqueness(callable $write): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException $e) {
            $field = in_array('code', $e->columns, true) ? 'code' : 'name';

            throw ValidationException::withMessages([$field => __('validation.unique', ['attribute' => __('validation.attributes.'.$field)])]);
        }
    }
}
