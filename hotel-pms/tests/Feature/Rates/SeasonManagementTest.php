<?php

namespace Tests\Feature\Rates;

use App\Enums\Role;
use App\Events\RatesChanged;
use App\Models\ActivityLog;
use App\Models\RatePlan;
use App\Models\RateSeason;
use App\Models\RateSeasonPrice;
use App\Models\RoomType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * FR-2.5 seasons: named ranges of nights with their own prices; active seasons never overlap.
 */
class SeasonManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private RatePlan $roomOnly;

    private RatePlan $breakfast;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00:00', 'UTC'));
        $this->manager = $this->actingAsStaff(Role::Manager);
        $type = RoomType::factory()->for($this->manager->hotel)->create(['code' => 'DBL']);
        $this->roomOnly = RatePlan::factory()->for($type)->create(['name' => 'Room only', 'code' => 'RO']);
        $this->breakfast = RatePlan::factory()->for($type)->create(['name' => 'Breakfast', 'code' => 'BB']);
    }

    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'High season',
            'first_night' => '2026-12-20',
            'last_night' => '2027-01-05',
            'is_active' => true,
            'prices' => [
                ['rate_plan_id' => $this->roomOnly->id, 'price' => '200000', 'weekend_price' => '240000'],
                ['rate_plan_id' => $this->breakfast->id, 'price' => '', 'weekend_price' => ''],
            ],
            ...$overrides,
        ];
    }

    public function test_a_season_is_created_with_prices_logged_and_announced(): void
    {
        $derived = RatePlan::factory()->derivedFrom($this->roomOnly)->create(['code' => 'NR']);
        Event::fake([RatesChanged::class]);

        $this->post('/admin/seasons', $this->payload())->assertRedirect('/admin/seasons')->assertSessionHas('success');

        $season = RateSeason::query()->sole();
        $this->assertSame(['2026-12-20', '2027-01-05'], [$season->first_night->toDateString(), $season->last_night->toDateString()]);
        $price = RateSeasonPrice::query()->sole();
        $this->assertSame([$this->roomOnly->id, '200000.00', '240000.00'], [$price->rate_plan_id, $price->price, $price->weekend_price]);

        $this->assertTrue(ActivityLog::query()->where('event', 'rate_season.created')->exists());
        $this->assertSame(['Room only (DBL)' => '200000.00 / 240000.00'], ActivityLog::query()->where('event', 'rate_season.prices_updated')->sole()->new_values);

        Event::assertDispatched(RatesChanged::class, fn (RatesChanged $event): bool => $event->ratePlanIds === [$this->roomOnly->id, $derived->id]
            && $event->from === '2026-12-20' && $event->to === '2027-01-05');
    }

    public function test_active_seasons_cannot_overlap(): void
    {
        $this->post('/admin/seasons', $this->payload());

        $this->from('/admin/seasons/create')->post('/admin/seasons', $this->payload(['name' => 'Festive', 'first_night' => '2027-01-05', 'last_night' => '2027-01-10']))
            ->assertSessionHasErrors(['first_night' => __('seasons.errors.overlap', ['name' => 'High season'])]);

        $this->post('/admin/seasons', $this->payload(['name' => 'Festive draft', 'first_night' => '2027-01-05', 'last_night' => '2027-01-10', 'is_active' => false]))
            ->assertSessionHasNoErrors();
        $this->post('/admin/seasons', $this->payload(['name' => 'After', 'first_night' => '2027-01-06', 'last_night' => '2027-01-10']))
            ->assertSessionHasNoErrors();

        try {
            DB::transaction(fn () => RateSeason::query()->create(['name' => 'Sneaky', 'first_night' => '2027-01-01', 'last_night' => '2027-01-02', 'is_active' => true]));
            $this->fail('An overlapping season was stored.');
        } catch (QueryException $e) {
            $this->assertSame('23P01', $e->getCode());
        }
    }

    public function test_prices_can_be_changed_and_removed(): void
    {
        $this->post('/admin/seasons', $this->payload());
        $season = RateSeason::query()->sole();

        $this->put("/admin/seasons/{$season->id}", $this->payload(['prices' => [
            ['rate_plan_id' => $this->breakfast->id, 'price' => '230000', 'weekend_price' => ''],
        ]]))->assertRedirect('/admin/seasons');

        $this->assertSame([$this->breakfast->id], RateSeasonPrice::query()->pluck('rate_plan_id')->all());
        $log = ActivityLog::query()->where('event', 'rate_season.prices_updated')->latest('id')->first();
        $this->assertSame(['Room only (DBL)' => '200000.00 / 240000.00'], $log->old_values);
        $this->assertSame(['Breakfast (DBL)' => '230000.00'], $log->new_values);

        $this->get("/admin/seasons/{$season->id}/edit")->assertInertia(fn (Assert $page) => $page
            ->component('Seasons/Edit')
            ->where('plans', fn ($plans): bool => collect($plans)->firstWhere('id', $this->breakfast->id)['price'] === '230000.00'));

        $this->delete("/admin/seasons/{$season->id}")->assertRedirect('/admin/seasons');
        $this->assertSame(0, RateSeasonPrice::query()->count());
    }

    public function test_derived_plans_have_no_season_prices_and_prices_are_validated(): void
    {
        $derived = RatePlan::factory()->derivedFrom($this->roomOnly)->create(['code' => 'NR']);

        $this->from('/admin/seasons/create')->post('/admin/seasons', $this->payload(['prices' => [['rate_plan_id' => $derived->id, 'price' => '1000']]]))
            ->assertSessionHasErrors('prices.0.rate_plan_id');
        $this->from('/admin/seasons/create')->post('/admin/seasons', $this->payload(['prices' => [['rate_plan_id' => $this->roomOnly->id, 'price' => '0']]]))
            ->assertSessionHasErrors('prices.0.price');
        $this->from('/admin/seasons/create')->post('/admin/seasons', $this->payload(['prices' => [['rate_plan_id' => $this->roomOnly->id, 'price' => '12.345']]]))
            ->assertSessionHasErrors('prices.0.price');
        $this->from('/admin/seasons/create')->post('/admin/seasons', $this->payload(['last_night' => '2026-12-19']))
            ->assertSessionHasErrors('last_night');
    }

    public function test_only_rate_managers_edit_seasons(): void
    {
        $this->actingAsStaff(Role::Receptionist, [], $this->manager->hotel);

        $this->get('/admin/seasons')->assertForbidden();
        $this->post('/admin/seasons', $this->payload())->assertForbidden();
        $this->assertSame(0, RateSeason::query()->count());
    }
}
