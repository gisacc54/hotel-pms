<?php

namespace Tests\Feature\Rates;

use App\Enums\Role;
use App\Events\RatePlanChanged;
use App\Events\RatesChanged;
use App\Models\ActivityLog;
use App\Models\DailyRate;
use App\Models\Hotel;
use App\Models\RatePlan;
use App\Models\RatePlanOccupancyOption;
use App\Models\RateSeason;
use App\Models\RateSeasonPrice;
use App\Models\RoomType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * FR-2.4–2.9 rate plans: Admin and Manager; own or derived prices; prices by number of adults;
 * every resulting price above zero; changes announced for Channex (FR-3.7 groundwork).
 */
class RatePlanManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private RoomType $double;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00:00', 'UTC'));
        $this->manager = $this->actingAsStaff(Role::Manager);
        $this->double = RoomType::factory()->for($this->manager->hotel)->create(['name' => 'Double', 'code' => 'DBL', 'max_adults' => 3]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'room_type_id' => $this->double->id,
            'name' => 'Room only',
            'code' => 'ro',
            'meal_plan' => 'room_only',
            'price_source' => 'own',
            'base_price' => '150000',
            'weekend_price' => '',
            'pricing_mode' => 'per_room',
            'default_min_stay' => 1,
            ...$overrides,
        ];
    }

    private function roomOnly(array $attributes = []): RatePlan
    {
        return RatePlan::factory()->for($this->double)->create(['name' => 'Room only', 'code' => 'RO', 'base_price' => '150000.00', ...$attributes]);
    }

    public function test_a_plan_with_its_own_prices_is_created_logged_and_announced(): void
    {
        Event::fake([RatePlanChanged::class, RatesChanged::class]);

        $this->post('/admin/rate-plans', $this->payload(['weekend_price' => '180000.50']))
            ->assertRedirect('/admin/rate-plans')
            ->assertSessionHas('success', __('flash.rate_plan_created', ['name' => 'Room only']));

        $plan = RatePlan::query()->sole();
        $this->assertSame(['RO', '150000.00', '180000.50', $this->double->id], [$plan->code, $plan->base_price, $plan->weekend_price, $plan->room_type_id]);
        $this->assertTrue(ActivityLog::query()->where('event', 'rate_plan.created')->where('subject_label', 'Room only (DBL)')->exists());

        Event::assertDispatched(RatePlanChanged::class, fn (RatePlanChanged $event): bool => $event->action === 'created');
        Event::assertDispatched(RatesChanged::class, fn (RatesChanged $event): bool => $event->ratePlanIds === [$plan->id]
            && $event->from === '2026-10-01' && $event->to === '2028-09-29');
    }

    public function test_a_derived_plan_needs_a_parent_with_own_prices_of_the_same_room_type(): void
    {
        $roomOnly = $this->roomOnly();
        $twin = RoomType::factory()->for($this->manager->hotel)->create(['code' => 'TWN']);
        $twinPlan = RatePlan::factory()->for($twin)->create();
        $derived = RatePlan::factory()->derivedFrom($roomOnly)->create(['code' => 'NR1']);
        $base = ['name' => 'Non-refundable', 'code' => 'NR', 'price_source' => 'derived', 'derived_adjust_type' => 'percent', 'derived_adjust_value' => '-10'];

        $this->from('/admin/rate-plans/create')->post('/admin/rate-plans', $this->payload([...$base, 'parent_rate_plan_id' => $twinPlan->id]))->assertSessionHasErrors('parent_rate_plan_id');
        $this->from('/admin/rate-plans/create')->post('/admin/rate-plans', $this->payload([...$base, 'parent_rate_plan_id' => $derived->id]))->assertSessionHasErrors('parent_rate_plan_id');
        $this->from('/admin/rate-plans/create')->post('/admin/rate-plans', $this->payload([...$base, 'parent_rate_plan_id' => $roomOnly->id, 'derived_adjust_value' => '-100']))->assertSessionHasErrors('derived_adjust_value');

        $this->post('/admin/rate-plans', $this->payload([...$base, 'parent_rate_plan_id' => $roomOnly->id]))->assertSessionHasNoErrors()->assertRedirect('/admin/rate-plans');

        $plan = RatePlan::query()->where('code', 'NR')->sole();
        $this->assertSame($roomOnly->id, $plan->parent_rate_plan_id);
        $this->assertNull($plan->base_price);
        $this->assertSame('-10.0000', $plan->derived_adjust_value);
    }

    public function test_a_derived_plan_may_never_price_at_zero_or_less(): void
    {
        $roomOnly = $this->roomOnly();
        $season = RateSeason::factory()->for($this->manager->hotel)->create(['first_night' => '2026-12-20', 'last_night' => '2026-12-31']);
        (new RateSeasonPrice)->forceFill(['rate_season_id' => $season->id, 'rate_plan_id' => $roomOnly->id, 'price' => '90000.00'])->save();

        $this->from('/admin/rate-plans/create')->post('/admin/rate-plans', $this->payload([
            'name' => 'Promo', 'code' => 'PRM', 'price_source' => 'derived', 'parent_rate_plan_id' => $roomOnly->id,
            'derived_adjust_type' => 'amount', 'derived_adjust_value' => '-100000',
        ]))->assertSessionHasErrors(['derived_adjust_value' => __('rate_plans.errors.price_not_positive', ['night' => '2026-12-20'])]);

        $this->assertSame(1, RatePlan::query()->count(), 'nothing was saved');
    }

    public function test_prices_by_number_of_adults(): void
    {
        $this->post('/admin/rate-plans', $this->payload([
            'pricing_mode' => 'per_occupancy', 'primary_adults' => 2,
            'occupancy_options' => [
                ['adults' => 1, 'adjust_type' => 'percent', 'adjust_value' => '-15'],
                ['adults' => 2, 'adjust_type' => '', 'adjust_value' => ''],
                ['adults' => 3, 'adjust_type' => 'amount', 'adjust_value' => '20000'],
            ],
        ]))->assertSessionHasNoErrors()->assertRedirect('/admin/rate-plans');

        $plan = RatePlan::query()->sole();
        $options = RatePlanOccupancyOption::query()->where('rate_plan_id', $plan->id)->orderBy('adults')->get();
        $this->assertSame([1, 2, 3], $options->pluck('adults')->all());
        $this->assertSame([false, true, false], $options->pluck('is_primary')->all());
        $this->assertSame(['-15.0000', null, '20000.0000'], $options->pluck('adjust_value')->all());

        $log = ActivityLog::query()->where('event', 'rate_plan.occupancy_updated')->sole();
        $this->assertSame(['adults_1' => 'percent:-15.0000', 'adults_2' => 'primary', 'adults_3' => 'amount:20000.0000'], $log->new_values);

        // Switching the main occupancy and going back to one price per room.
        $this->put("/admin/rate-plans/{$plan->id}", $this->payload(['pricing_mode' => 'per_occupancy', 'primary_adults' => 3, 'occupancy_options' => []]))->assertSessionHasNoErrors();
        $this->assertSame(3, RatePlanOccupancyOption::query()->where('is_primary', true)->value('adults'));
        $this->put("/admin/rate-plans/{$plan->id}", $this->payload())->assertSessionHasNoErrors();
        $this->assertSame(0, RatePlanOccupancyOption::query()->count());
    }

    public function test_updates_announce_price_changes_for_the_plan_and_its_derived_plans(): void
    {
        $roomOnly = $this->roomOnly();
        $derived = RatePlan::factory()->derivedFrom($roomOnly)->create(['code' => 'NR']);
        Event::fake([RatePlanChanged::class, RatesChanged::class]);

        $this->put("/admin/rate-plans/{$roomOnly->id}", $this->payload(['name' => 'Room only (renamed)']))->assertRedirect('/admin/rate-plans');
        Event::assertDispatched(RatePlanChanged::class, fn (RatePlanChanged $event): bool => $event->changed === ['name']);
        Event::assertNotDispatched(RatesChanged::class);

        $this->put("/admin/rate-plans/{$roomOnly->id}", $this->payload(['name' => 'Room only (renamed)', 'base_price' => '160000']))->assertRedirect('/admin/rate-plans');
        Event::assertDispatched(RatesChanged::class, fn (RatesChanged $event): bool => $event->ratePlanIds === [$roomOnly->id, $derived->id]);

        $log = ActivityLog::query()->where('event', 'rate_plan.updated')->where('subject_id', $roomOnly->id)->latest('id')->first();
        $this->assertSame(['base_price' => '150000.00'], $log->old_values);
        $this->assertSame($this->manager->id, $log->user_id);
    }

    public function test_names_and_codes_are_unique_per_room_type(): void
    {
        $this->roomOnly();
        $twin = RoomType::factory()->for($this->manager->hotel)->create();

        $this->from('/admin/rate-plans/create')->post('/admin/rate-plans', $this->payload(['name' => 'ROOM ONLY', 'code' => 'X']))->assertSessionHasErrors('name');
        $this->from('/admin/rate-plans/create')->post('/admin/rate-plans', $this->payload(['name' => 'Other', 'code' => 'ro']))->assertSessionHasErrors('code');
        $this->post('/admin/rate-plans', $this->payload(['room_type_id' => $twin->id]))->assertSessionHasNoErrors();
    }

    public function test_a_plan_with_derived_plans_keeps_its_own_prices_and_cannot_be_deleted(): void
    {
        $roomOnly = $this->roomOnly();
        $other = RatePlan::factory()->for($this->double)->create(['code' => 'OTH']);
        $derived = RatePlan::factory()->derivedFrom($roomOnly)->create(['code' => 'NR']);
        (new DailyRate)->forceFill(['rate_plan_id' => $derived->id, 'date' => '2026-12-01', 'stop_sell' => true])->save();

        $this->from("/admin/rate-plans/{$roomOnly->id}/edit")->put("/admin/rate-plans/{$roomOnly->id}", $this->payload([
            'price_source' => 'derived', 'parent_rate_plan_id' => $other->id, 'derived_adjust_type' => 'percent', 'derived_adjust_value' => '5',
        ]))->assertSessionHasErrors(['price_source' => __('rate_plans.errors.parent_cannot_be_derived')]);

        $this->from('/admin/rate-plans')->delete("/admin/rate-plans/{$roomOnly->id}")->assertSessionHas('error', __('rate_plans.errors.has_derived'));
        $this->assertModelExists($roomOnly);

        $this->delete("/admin/rate-plans/{$derived->id}")->assertRedirect('/admin/rate-plans');
        $this->assertModelMissing($derived);
        $this->assertSame(0, DailyRate::query()->count(), 'daily values go with the plan');
    }

    public function test_the_currency_locks_once_a_plan_exists(): void
    {
        $admin = $this->actingAsStaff(Role::Admin, [], $this->manager->hotel);
        $this->forgetHotelContext();
        $this->assertFalse($admin->hotel->fresh()->currencyIsLocked());

        $this->roomOnly();

        $this->assertTrue($admin->hotel->fresh()->currencyIsLocked());
    }

    public function test_the_index_and_forms(): void
    {
        $roomOnly = $this->roomOnly(['weekend_price' => '180000.00']);
        RatePlan::factory()->derivedFrom($roomOnly)->create(['name' => 'Non-refundable', 'code' => 'NR']);

        $this->get('/admin/rate-plans')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('RatePlans/Index')
            ->has('plans.data', 2)
            ->where('plans.data.0.name', 'Non-refundable')
            ->where('plans.data.0.parent.name', 'Room only')
            ->where('plans.data.1.base_price', '150000.00'));

        $this->get('/admin/rate-plans/create')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('RatePlans/Create')
            ->where('parentPlans.0.value', (string) $roomOnly->id)
            ->has('mealPlanOptions', 5));

        $this->get("/admin/rate-plans/{$roomOnly->id}/edit")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('RatePlans/Edit')
            ->where('plan.has_derived', true)
            ->where('plan.price_source', 'own')
            ->where('deleteBlockedReason', __('rate_plans.errors.has_derived')));
    }

    public function test_other_hotels_and_other_roles_are_refused(): void
    {
        $foreignPlan = $this->inAnotherHotel(fn (Hotel $hotel) => RatePlan::factory()->for(RoomType::factory()->for($hotel))->create());

        $this->get("/admin/rate-plans/{$foreignPlan->id}/edit")->assertNotFound();
        $this->from('/admin/rate-plans/create')->post('/admin/rate-plans', $this->payload([
            'price_source' => 'derived', 'parent_rate_plan_id' => $foreignPlan->id, 'derived_adjust_type' => 'percent', 'derived_adjust_value' => '-10',
        ]))->assertSessionHasErrors('parent_rate_plan_id');

        $plan = $this->roomOnly();

        foreach ([Role::Receptionist, Role::Housekeeping, Role::Accountant] as $role) {
            $this->actingAsStaff($role, [], $this->manager->hotel);

            $this->get('/admin/rate-plans')->assertForbidden();
            $this->post('/admin/rate-plans', $this->payload(['code' => 'X1']))->assertForbidden();
            $this->put("/admin/rate-plans/{$plan->id}", $this->payload(['base_price' => '1']))->assertForbidden();
            $this->delete("/admin/rate-plans/{$plan->id}")->assertForbidden();
        }

        $this->assertSame('150000.00', $plan->fresh()->base_price);
    }
}
