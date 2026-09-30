<?php

namespace Tests\Feature\Rates;

use App\Models\DailyRate;
use App\Models\Hotel;
use App\Models\RatePlan;
use App\Models\RatePlanOccupancyOption;
use App\Models\RateSeason;
use App\Models\RateSeasonPrice;
use App\Models\RoomType;
use App\Services\Rates\RateResolver;
use App\Services\Rates\ResolvedRate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Price calculation (CLAUDE.md "Testing"; FR-2.5–2.8): base, weekend, seasons, daily overrides,
 * derived rates, occupancy prices and restrictions, all rounded half up per line.
 *
 * Dates used: Thu 3 Dec 2026 (weekday), Fri 4 Dec and Sat 5 Dec (weekend nights by default).
 */
class RateResolverTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotel;

    private RoomType $type;

    private RatePlan $roomOnly;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotel = Hotel::factory()->create(['currency' => 'TZS']);
        $this->type = RoomType::factory()->for($this->hotel)->create(['max_adults' => 3]);
        $this->roomOnly = $this->inHotel($this->hotel, fn () => RatePlan::factory()->for($this->type)->create([
            'name' => 'Room only', 'base_price' => '150000.00', 'weekend_price' => '180000.00',
        ]));
    }

    /**
     * @return array<string, ResolvedRate>
     */
    private function nights(RatePlan $plan, string $from = '2026-12-03', string $to = '2026-12-05'): array
    {
        return $this->inHotel($this->hotel, fn (): array => app(RateResolver::class)->resolve([$plan], CarbonImmutable::parse($from), CarbonImmutable::parse($to))[$plan->id]);
    }

    /**
     * @return array<string, string>
     */
    private function prices(RatePlan $plan, string $from = '2026-12-03', string $to = '2026-12-05'): array
    {
        return array_map(fn (ResolvedRate $rate): string => $rate->price->toDecimal(), $this->nights($plan, $from, $to));
    }

    private function derived(string $type, string $value, array $attributes = []): RatePlan
    {
        return $this->inHotel($this->hotel, fn () => RatePlan::factory()->derivedFrom($this->roomOnly, $type, $value)->create($attributes));
    }

    public function test_base_and_weekend_prices(): void
    {
        $this->assertSame(['2026-12-03' => '150000.00', '2026-12-04' => '180000.00', '2026-12-05' => '180000.00'], $this->prices($this->roomOnly));
        $this->assertSame(['base', 'weekend', 'weekend'], array_values(array_map(fn (ResolvedRate $rate): string => $rate->source, $this->nights($this->roomOnly))));

        $this->hotel->update(['weekend_nights' => [4]]);
        $this->assertSame(['2026-12-03' => '180000.00', '2026-12-04' => '150000.00', '2026-12-05' => '150000.00'], $this->prices($this->roomOnly), 'Thursday nights only');
    }

    public function test_season_prices_replace_the_normal_prices_inside_the_season(): void
    {
        $this->inHotel($this->hotel, function (): void {
            $season = RateSeason::factory()->for($this->hotel)->create(['first_night' => '2026-12-04', 'last_night' => '2026-12-31']);
            (new RateSeasonPrice)->forceFill(['rate_season_id' => $season->id, 'rate_plan_id' => $this->roomOnly->id, 'price' => '200000.00', 'weekend_price' => '240000.00'])->save();
            RateSeason::factory()->for($this->hotel)->create(['first_night' => '2026-12-01', 'last_night' => '2026-12-03', 'is_active' => false]);
        });

        $this->assertSame(['2026-12-03' => '150000.00', '2026-12-04' => '240000.00', '2026-12-05' => '240000.00'], $this->prices($this->roomOnly));
        $this->assertSame('200000.00', $this->prices($this->roomOnly, '2026-12-07', '2026-12-07')['2026-12-07']);
        $this->assertSame('season_weekend', $this->nights($this->roomOnly)['2026-12-04']->source);
    }

    public function test_a_daily_override_wins(): void
    {
        $this->inHotel($this->hotel, fn () => (new DailyRate)->forceFill(['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-12-04', 'price' => '99000.00'])->save());

        $nights = $this->nights($this->roomOnly);
        $this->assertSame('99000.00', $nights['2026-12-04']->price->toDecimal());
        $this->assertSame('override', $nights['2026-12-04']->source);
        $this->assertSame(['price'], $nights['2026-12-04']->overridden);
        $this->assertSame([], $nights['2026-12-03']->overridden);
    }

    public function test_derived_plans_follow_their_parent_and_round_half_up(): void
    {
        $nonRefundable = $this->derived('percent', '-10');
        $amount = $this->derived('amount', '-5000');

        $this->assertSame(['2026-12-03' => '135000.00', '2026-12-04' => '162000.00', '2026-12-05' => '162000.00'], $this->prices($nonRefundable));
        $this->assertSame('145000.00', $this->prices($amount)['2026-12-03']);
        $this->assertSame('derived', $this->nights($nonRefundable)['2026-12-03']->source);

        // The parent's own overrides pass through; a price override on the derived plan is ignored.
        $this->inHotel($this->hotel, function () use ($nonRefundable): void {
            (new DailyRate)->forceFill(['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-12-03', 'price' => '100.05'])->save();
            (new DailyRate)->forceFill(['rate_plan_id' => $nonRefundable->id, 'date' => '2026-12-03', 'price' => '1.00'])->save();
        });
        $half = $this->derived('percent', '-50');

        $this->assertSame('90.05', $this->prices($nonRefundable)['2026-12-03'], '100.05 − 10 % = 90.045 → 90.05');
        $this->assertSame('50.03', $this->prices($half)['2026-12-03'], '100.05 − 50 % = 50.025 → 50.03');
    }

    public function test_restrictions_come_from_the_night_the_plan_or_the_parent(): void
    {
        $this->roomOnly->update(['default_min_stay' => 2, 'default_closed_to_arrival' => true]);
        $inheriting = $this->derived('percent', '-10');
        $own = $this->derived('percent', '-10', ['inherits_restrictions' => false, 'default_min_stay' => 3, 'default_max_stay' => 7]);

        $this->inHotel($this->hotel, function () use ($inheriting): void {
            (new DailyRate)->forceFill(['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-12-04', 'min_stay' => 4, 'stop_sell' => true])->save();
            (new DailyRate)->forceFill(['rate_plan_id' => $inheriting->id, 'date' => '2026-12-05', 'closed_to_arrival' => false])->save();
        });

        $parent = $this->nights($this->roomOnly);
        $this->assertSame([2, true, false], [$parent['2026-12-03']->minStay, $parent['2026-12-03']->closedToArrival, $parent['2026-12-03']->stopSell]);
        $this->assertSame([4, true], [$parent['2026-12-04']->minStay, $parent['2026-12-04']->stopSell]);
        $this->assertSame(['min_stay', 'stop_sell'], $parent['2026-12-04']->overridden);

        $child = $this->nights($inheriting);
        $this->assertSame([4, true], [$child['2026-12-04']->minStay, $child['2026-12-04']->stopSell], 'follows the parent, including its overrides');
        $this->assertFalse($child['2026-12-05']->closedToArrival, 'its own override wins');
        $this->assertTrue($child['2026-12-03']->closedToArrival);

        $separate = $this->nights($own);
        $this->assertSame([3, 7, false], [$separate['2026-12-04']->minStay, $separate['2026-12-04']->maxStay, $separate['2026-12-04']->stopSell]);
        $this->assertNull($parent['2026-12-03']->maxStay, 'no maximum stay');
    }

    public function test_occupancy_prices(): void
    {
        $this->roomOnly->update(['pricing_mode' => 'per_occupancy', 'weekend_price' => null]);
        $this->inHotel($this->hotel, function (): void {
            foreach ([[1, false, 'percent', '-15'], [2, true, null, null], [3, false, 'amount', '20000']] as [$adults, $primary, $type, $value]) {
                (new RatePlanOccupancyOption)->forceFill(['rate_plan_id' => $this->roomOnly->id, 'adults' => $adults, 'is_primary' => $primary, 'adjust_type' => $type, 'adjust_value' => $value])->save();
            }
        });
        $derived = $this->derived('percent', '-10');

        $rate = $this->nights($this->roomOnly)['2026-12-03'];
        $this->assertSame(2, $rate->primaryAdults);
        $this->assertSame([1 => '127500.00', 2 => '150000.00', 3 => '170000.00'], array_map(fn ($price) => $price->toDecimal(), $rate->occupancyPrices));

        $child = $this->nights($derived)['2026-12-03'];
        $this->assertSame([1 => '114750.00', 2 => '135000.00', 3 => '155000.00'], array_map(fn ($price) => $price->toDecimal(), $child->occupancyPrices));
        $this->assertSame(2, $child->primaryAdults);
    }

    public function test_per_room_plans_sell_at_the_room_types_maximum_adults(): void
    {
        $rate = $this->nights($this->roomOnly)['2026-12-03'];

        $this->assertSame(3, $rate->primaryAdults);
        $this->assertSame([], $rate->occupancyPrices);
    }

    public function test_currencies_without_minor_units_round_to_whole_amounts(): void
    {
        $hotel = Hotel::factory()->create(['currency' => 'UGX']);
        $type = RoomType::factory()->for($hotel)->create();
        [$parent, $child] = $this->inHotel($hotel, function () use ($type): array {
            $parent = RatePlan::factory()->for($type)->create(['base_price' => '100001.00']);

            return [$parent, RatePlan::factory()->derivedFrom($parent, 'percent', '-10')->create()];
        });

        $price = $this->inHotel($hotel, fn () => app(RateResolver::class)->resolve([$child], CarbonImmutable::parse('2026-12-03'), CarbonImmutable::parse('2026-12-03'))[$child->id]['2026-12-03']->price);
        $this->assertSame('90001', $price->toDecimal(), '90,000.9 → 90,001');
        $this->assertNotNull($parent);
    }
}
