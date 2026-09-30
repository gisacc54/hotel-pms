<?php

namespace Tests\Feature\Rates;

use App\Enums\Role;
use App\Events\AvailabilityChanged;
use App\Events\RatePlanChanged;
use App\Events\RatesChanged;
use App\Models\RatePlan;
use App\Models\RateSeason;
use App\Models\RateSeasonPrice;
use App\Models\Room;
use App\Models\RoomBlock;
use App\Models\RoomType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * FR-3.7 groundwork: every change to availability, prices or restrictions announces itself
 * inside its transaction, so the Channex module (M5) can queue it. Paths not covered by the
 * feature tests of each screen are checked here.
 */
class ChangeEventsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private RoomType $type;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00:00', 'UTC'));
        $this->admin = $this->actingAsStaff(Role::Admin);
        $this->type = RoomType::factory()->for($this->admin->hotel)->create();
    }

    public function test_room_ranges_deletions_and_block_releases_announce_availability(): void
    {
        $room = Room::factory()->for($this->type)->create();
        $this->post('/admin/room-blocks', ['room_ids' => [$room->id], 'first_night' => '2026-10-10', 'last_night' => '2026-10-11', 'reason' => 'Paint']);
        $block = RoomBlock::query()->sole();
        Event::fake([AvailabilityChanged::class]);

        $this->post('/admin/rooms/range', ['room_type_id' => $this->type->id, 'first_number' => 1, 'last_number' => 3]);
        Event::assertDispatched(AvailabilityChanged::class, fn (AvailabilityChanged $event): bool => $event->reason === 'rooms_created' && $event->roomTypeIds === [$this->type->id]);

        $this->delete('/admin/rooms/'.Room::query()->where('number', '1')->value('id'));
        Event::assertDispatched(AvailabilityChanged::class, fn (AvailabilityChanged $event): bool => $event->reason === 'room_deleted');

        $this->patch("/admin/room-blocks/{$block->id}/release");
        Event::assertDispatched(AvailabilityChanged::class, fn (AvailabilityChanged $event): bool => $event->reason === 'room_block_released'
            && $event->from === '2026-10-10' && $event->to === '2026-10-11');
    }

    public function test_season_changes_and_plan_deletions_announce_rates(): void
    {
        $plan = RatePlan::factory()->for($this->type)->create();
        $season = RateSeason::factory()->for($this->admin->hotel)->create(['first_night' => '2026-12-20', 'last_night' => '2027-01-05']);
        (new RateSeasonPrice)->forceFill(['rate_season_id' => $season->id, 'rate_plan_id' => $plan->id, 'price' => '150000.00'])->save();
        Event::fake([RatesChanged::class, RatePlanChanged::class]);

        $this->put("/admin/seasons/{$season->id}", [
            'name' => $season->name, 'first_night' => '2027-01-01', 'last_night' => '2027-01-10', 'is_active' => true,
            'prices' => [['rate_plan_id' => $plan->id, 'price' => '150000']],
        ])->assertSessionHasNoErrors();

        // Both the old and the new nights are re-sent.
        Event::assertDispatched(RatesChanged::class, fn (RatesChanged $event): bool => $event->from === '2026-12-20' && $event->to === '2027-01-05');
        Event::assertDispatched(RatesChanged::class, fn (RatesChanged $event): bool => $event->from === '2027-01-01' && $event->to === '2027-01-10');

        $this->delete("/admin/seasons/{$season->id}");
        Event::assertDispatchedTimes(RatesChanged::class, 3);

        $this->delete("/admin/rate-plans/{$plan->id}");
        Event::assertDispatched(RatePlanChanged::class, fn (RatePlanChanged $event): bool => $event->action === 'deleted' && $event->ratePlan->id === $plan->id);
    }
}
