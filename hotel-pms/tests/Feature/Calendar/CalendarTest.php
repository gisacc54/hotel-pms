<?php

namespace Tests\Feature\Calendar;

use App\Enums\Role;
use App\Events\RatesChanged;
use App\Models\ActivityLog;
use App\Models\DailyRate;
use App\Models\Hotel;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Tax;
use App\Models\User;
use App\Services\Calendar\CalendarGrid;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * FR-3.1–3.4 the availability and rates calendar: who sees and edits it (PRD §14, §7.1), staged
 * edits saved together, bulk updates, and the rules every change must respect.
 * "Today" is 1 Oct 2026 at the hotel (Dar es Salaam).
 */
class CalendarTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private RoomType $double;

    private RatePlan $roomOnly;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00:00', 'UTC'));
        $this->manager = $this->actingAsStaff(Role::Manager);
        $this->double = RoomType::factory()->for($this->manager->hotel)->create(['name' => 'Double', 'code' => 'DBL', 'max_adults' => 2]);
        Room::factory()->for($this->double)->count(4)->create();
        $this->roomOnly = RatePlan::factory()->for($this->double)->create(['name' => 'Room only', 'code' => 'RO', 'base_price' => '100000.00', 'weekend_price' => '120000.00']);
    }

    private function derived(string $type = 'percent', string $value = '-10'): RatePlan
    {
        return RatePlan::factory()->derivedFrom($this->roomOnly, $type, $value)->create(['name' => 'Non-refundable', 'code' => 'NR']);
    }

    private function override(RatePlan $plan, string $date): ?DailyRate
    {
        return DailyRate::query()->where('rate_plan_id', $plan->id)->whereDate('date', $date)->first();
    }

    public function test_the_grid_shows_availability_prices_with_tax_and_restrictions(): void
    {
        Tax::factory()->for($this->manager->hotel)->percent('18', inclusive: true)->create(['name' => 'VAT']);
        Tax::factory()->for($this->manager->hotel)->fixed('1500', 'per_person_night')->create(['name' => 'Levy']);

        $this->get('/admin/calendar')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Calendar/Index')
            ->where('range.from', '2026-10-01')
            ->where('range.to', '2026-10-14')
            ->where('range.last', '2028-09-29')
            ->where('can', ['edit_rates' => true, 'block_rooms' => true])
            ->has('grid.dates', 14)
            ->where('grid.dates.0', ['date' => '2026-10-01', 'weekday' => 4, 'weekend' => false])
            ->where('grid.dates.1.weekend', true)
            ->where('grid.types.0.capacity', 4)
            ->where('grid.types.0.available.0', 4)
            ->where('grid.types.0.plans.0.price.0', '100000.00')
            ->where('grid.types.0.plans.0.price.1', '120000.00')
            ->where('grid.types.0.plans.0.price_with_tax.0', '103000.00')
            ->where('grid.types.0.plans.0.min_stay.0', 1)
            ->where('grid.types.0.plans.0.stop_sell.0', false));

        $this->get('/admin/calendar?from=2026-01-01&days=31')->assertInertia(fn (Assert $page) => $page
            ->where('range.from', '2026-10-01')
            ->has('grid.dates', 31));
        $this->get('/admin/calendar?from=2030-01-01')->assertInertia(fn (Assert $page) => $page
            ->where('range.to', '2028-09-29'));
    }

    public function test_receptionists_and_accountants_only_read_it(): void
    {
        foreach ([Role::Receptionist, Role::Accountant] as $role) {
            $this->actingAsStaff($role, [], $this->manager->hotel);

            $this->get('/admin/calendar')->assertOk()->assertInertia(fn (Assert $page) => $page->where('can', ['edit_rates' => false, 'block_rooms' => false]));
            $this->post('/admin/calendar/changes', ['changes' => [['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-10-05', 'field' => 'price', 'value' => '1']]])->assertForbidden();
            $this->post('/admin/calendar/bulk', ['from' => '2026-10-05', 'to' => '2026-10-06', 'weekdays' => [1], 'lines' => []])->assertForbidden();
        }

        $this->actingAsStaff(Role::Housekeeping, [], $this->manager->hotel);
        $this->get('/admin/calendar')->assertForbidden();

        $this->assertSame(0, DailyRate::query()->count());
    }

    public function test_staged_edits_are_saved_together_logged_and_announced(): void
    {
        $derived = $this->derived();
        Event::fake([RatesChanged::class]);

        $this->from('/admin/calendar?from=2026-10-01')->post('/admin/calendar/changes', ['changes' => [
            ['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-10-05', 'field' => 'price', 'value' => '95000'],
            ['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-10-05', 'field' => 'min_stay', 'value' => 2],
            ['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-10-07', 'field' => 'stop_sell', 'value' => true],
            ['rate_plan_id' => $derived->id, 'date' => '2026-10-06', 'field' => 'closed_to_arrival', 'value' => true],
        ]])->assertRedirect('/admin/calendar?from=2026-10-01')->assertSessionHas('success', trans_choice('flash.rates_saved', 4, ['count' => 4]));

        $row = $this->override($this->roomOnly, '2026-10-05');
        $this->assertSame(['95000.00', 2, null, $this->manager->id], [$row->price, $row->min_stay, $row->stop_sell, $row->updated_by]);
        $this->assertTrue($this->override($this->roomOnly, '2026-10-07')->stop_sell);
        $this->assertTrue($this->override($derived, '2026-10-06')->closed_to_arrival);

        $logs = ActivityLog::query()->where('event', 'rates.updated')->orderBy('id')->get();
        $this->assertCount(2, $logs, 'one entry per rate plan');
        $this->assertSame($logs[0]->batch_id, $logs[1]->batch_id);
        $this->assertSame($this->manager->id, $logs[0]->user_id);
        $this->assertEquals(['2026-10-05.price' => '95000.00', '2026-10-05.min_stay' => 2, '2026-10-07.stop_sell' => true], $logs[0]->new_values);
        $this->assertEquals(['2026-10-05.price' => null, '2026-10-05.min_stay' => null, '2026-10-07.stop_sell' => null], $logs[0]->old_values);
        $this->assertSame('95000.00', $logs[0]->new_values['2026-10-05.price']);

        Event::assertDispatched(RatesChanged::class, fn (RatesChanged $event): bool => $event->ratePlanIds === [$this->roomOnly->id, $derived->id]
            && $event->from === '2026-10-05' && $event->to === '2026-10-07' && $event->reason === 'calendar');

        // Back to the plan's rules: the override row disappears once every value is cleared.
        $this->post('/admin/calendar/changes', ['changes' => [
            ['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-10-05', 'field' => 'price', 'value' => null],
            ['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-10-05', 'field' => 'min_stay', 'value' => null],
        ]])->assertSessionHasNoErrors();
        $this->assertNull($this->override($this->roomOnly, '2026-10-05'));
    }

    public function test_the_activity_log_names_the_night_and_value(): void
    {
        $this->post('/admin/calendar/changes', ['changes' => [['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-10-05', 'field' => 'price', 'value' => '95000']]]);

        $this->get('/admin/activity-log?event=rates.updated')->assertInertia(fn (Assert $page) => $page
            ->where('entries.data.0.subject_label', 'Room only (DBL)')
            ->where('entries.data.0.user.name', $this->manager->name)
            ->where('entries.data.0.changes.0.label', '2026-10-05 · '.__('enums.rate_field.price'))
            ->where('entries.data.0.changes.0.new', '95000.00'));
    }

    public function test_every_change_respects_the_rules(): void
    {
        $derived = $this->derived('amount', '-5000');
        $cases = [
            'derived price' => [['rate_plan_id' => $derived->id, 'date' => '2026-10-05', 'field' => 'price', 'value' => '90000']],
            'past night' => [['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-09-30', 'field' => 'price', 'value' => '90000']],
            'beyond the horizon' => [['rate_plan_id' => $this->roomOnly->id, 'date' => '2028-09-30', 'field' => 'price', 'value' => '90000']],
            'derived price at zero' => [['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-10-05', 'field' => 'price', 'value' => '5000']],
            'maximum below minimum' => [
                ['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-10-05', 'field' => 'min_stay', 'value' => 3],
                ['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-10-05', 'field' => 'max_stay', 'value' => 2],
            ],
        ];

        foreach ($cases as $case => $changes) {
            $this->from('/admin/calendar')->post('/admin/calendar/changes', ['changes' => $changes])->assertSessionHasErrors('changes', null, 'default');
            $this->assertSame(0, DailyRate::query()->count(), $case);
        }

        $foreign = $this->inAnotherHotel(fn (Hotel $hotel) => RatePlan::factory()->for(RoomType::factory()->for($hotel))->create());
        $this->from('/admin/calendar')->post('/admin/calendar/changes', ['changes' => [['rate_plan_id' => $foreign->id, 'date' => '2026-10-05', 'field' => 'stop_sell', 'value' => true]]])
            ->assertSessionHasErrors('changes.0.rate_plan_id');
        $this->from('/admin/calendar')->post('/admin/calendar/changes', ['changes' => [['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-10-05', 'field' => 'price', 'value' => '0']]])
            ->assertSessionHasErrors('changes.0.value');
    }

    public function test_bulk_update_all_fridays_and_saturdays_in_december_plus_20_percent(): void
    {
        $derived = $this->derived();
        $this->post('/admin/calendar/changes', ['changes' => [['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-12-04', 'field' => 'price', 'value' => '99999.99']]]);
        Event::fake([RatesChanged::class]);

        $this->from('/admin/calendar')->post('/admin/calendar/bulk', [
            'from' => '2026-12-01', 'to' => '2026-12-31', 'weekdays' => [5, 6],
            'lines' => [['rate_plan_ids' => [$this->roomOnly->id], 'field' => 'price', 'operation' => 'increase_percent', 'value' => '20']],
        ])->assertRedirect('/admin/calendar')->assertSessionHas('success', trans_choice('flash.rates_bulk_saved', 8, ['count' => 8]));

        $prices = DailyRate::query()->where('rate_plan_id', $this->roomOnly->id)->orderBy('date')->get()
            ->mapWithKeys(fn (DailyRate $rate): array => [$rate->date->toDateString() => $rate->price])->all();
        $this->assertSame([
            '2026-12-04' => '119999.99', '2026-12-05' => '144000.00', '2026-12-11' => '144000.00', '2026-12-12' => '144000.00',
            '2026-12-18' => '144000.00', '2026-12-19' => '144000.00', '2026-12-25' => '144000.00', '2026-12-26' => '144000.00',
        ], $prices, '99,999.99 × 1.2 = 119,999.988 → 119,999.99; weekend 120,000 × 1.2 = 144,000');

        // Plans are listed by name: 0 = Non-refundable (derived), 1 = Room only.
        $this->get('/admin/calendar?from=2026-12-01&days=14')->assertInertia(fn (Assert $page) => $page
            ->where('grid.types.0.plans.1.price.2', '100000.00')
            ->where('grid.types.0.plans.1.price.3', '119999.99')
            ->where('grid.types.0.plans.0.price.4', '129600.00'));

        $log = ActivityLog::query()->where('event', 'rates.bulk_updated')->sole();
        $this->assertEquals(['from' => '2026-12-01', 'to' => '2026-12-31', 'weekdays' => [5, 6], 'lines' => 1, 'values' => 8, 'first_night' => '2026-12-04', 'last_night' => '2026-12-26'], $log->properties);
        Event::assertDispatched(RatesChanged::class, fn (RatesChanged $event): bool => $event->ratePlanIds === [$this->roomOnly->id, $derived->id]
            && $event->from === '2026-12-04' && $event->to === '2026-12-26' && $event->reason === 'bulk');
    }

    public function test_bulk_update_with_several_lines_and_restrictions(): void
    {
        $breakfast = RatePlan::factory()->for($this->double)->create(['name' => 'Breakfast', 'code' => 'BB', 'base_price' => '130000.00']);

        $this->post('/admin/calendar/bulk', [
            'from' => '2026-12-01', 'to' => '2027-05-31', 'weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'lines' => [
                ['rate_plan_ids' => [$this->roomOnly->id], 'field' => 'price', 'operation' => 'set', 'value' => '110000'],
                ['rate_plan_ids' => [$breakfast->id], 'field' => 'min_stay', 'operation' => 'set', 'value' => 2],
                ['rate_plan_ids' => [$this->roomOnly->id, $breakfast->id], 'field' => 'closed_to_departure', 'operation' => 'set', 'value' => true],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame(182, DailyRate::query()->where('rate_plan_id', $this->roomOnly->id)->count());
        $this->assertSame([182, 182], [
            DailyRate::query()->where('rate_plan_id', $breakfast->id)->where('min_stay', 2)->count(),
            DailyRate::query()->where('rate_plan_id', $breakfast->id)->where('closed_to_departure', true)->count(),
        ]);
        $log = ActivityLog::query()->where('event', 'rates.bulk_updated')->where('subject_id', $this->roomOnly->id)->sole();
        $this->assertNull($log->new_values, 'over 100 values: the entry keeps a count');
        $this->assertSame(364, $log->properties['values']);

        $this->post('/admin/calendar/bulk', [
            'from' => '2026-12-01', 'to' => '2027-05-31', 'weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'lines' => [
                ['rate_plan_ids' => [$this->roomOnly->id], 'field' => 'price', 'operation' => 'clear'],
                ['rate_plan_ids' => [$this->roomOnly->id], 'field' => 'closed_to_departure', 'operation' => 'clear'],
            ],
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, DailyRate::query()->where('rate_plan_id', $this->roomOnly->id)->count());
    }

    public function test_bulk_updates_are_validated(): void
    {
        $derived = $this->derived();
        $base = ['from' => '2026-12-01', 'to' => '2026-12-31', 'weekdays' => [5, 6]];

        $this->from('/admin/calendar')->post('/admin/calendar/bulk', [...$base, 'lines' => [['rate_plan_ids' => [$this->roomOnly->id], 'field' => 'min_stay', 'operation' => 'increase_percent', 'value' => '10']]])
            ->assertSessionHasErrors('lines.0.operation');
        $this->from('/admin/calendar')->post('/admin/calendar/bulk', [...$base, 'lines' => [['rate_plan_ids' => [$this->roomOnly->id], 'field' => 'price', 'operation' => 'decrease_percent', 'value' => '100']]])
            ->assertSessionHasErrors('lines.0.value');
        $this->from('/admin/calendar')->post('/admin/calendar/bulk', [...$base, 'lines' => [['rate_plan_ids' => [$this->roomOnly->id], 'field' => 'price', 'operation' => 'decrease_amount', 'value' => '120000']]])
            ->assertSessionHasErrors('lines.0.value');
        $this->from('/admin/calendar')->post('/admin/calendar/bulk', [...$base, 'lines' => [['rate_plan_ids' => [$derived->id], 'field' => 'price', 'operation' => 'set', 'value' => '1000']]])
            ->assertSessionHasErrors('changes');
        $this->from('/admin/calendar')->post('/admin/calendar/bulk', [...$base, 'weekdays' => [], 'lines' => [['rate_plan_ids' => [$this->roomOnly->id], 'field' => 'stop_sell', 'operation' => 'set', 'value' => true]]])
            ->assertSessionHasErrors('weekdays');

        $this->assertSame(0, DailyRate::query()->count());
    }

    /**
     * NFR-2: the calendar stays fast; 365 nights × 10 room types (20 rate plans) in under 3 s.
     */
    public function test_a_full_year_of_ten_room_types_builds_quickly(): void
    {
        $hotel = $this->manager->hotel;

        foreach (range(1, 9) as $i) {
            $type = RoomType::factory()->for($hotel)->create(['code' => "T{$i}"]);
            Room::factory()->for($type)->count(3)->create();
            RatePlan::factory()->for($type)->create(['weekend_price' => '150000.00']);
            RatePlan::factory()->for($type)->create();
        }

        RatePlan::factory()->for($this->double)->create(['code' => 'BB']);
        $grid = app(CalendarGrid::class);

        $started = hrtime(true);
        $result = $grid->build(CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2027-09-30'));
        $seconds = (hrtime(true) - $started) / 1e9;

        $this->assertCount(365, $result['dates']);
        $this->assertCount(10, $result['types']);
        $this->assertLessThan(3.0, $seconds, "Built in {$seconds} s");
    }
}
