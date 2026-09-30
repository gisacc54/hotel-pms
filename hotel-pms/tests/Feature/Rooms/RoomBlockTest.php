<?php

namespace Tests\Feature\Rooms;

use App\Enums\Role;
use App\Events\AvailabilityChanged;
use App\Models\ActivityLog;
use App\Models\Hotel;
use App\Models\Room;
use App\Models\RoomAssignment;
use App\Models\RoomBlock;
use App\Models\RoomType;
use App\Models\User;
use App\Services\Inventory\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * FR-3.5 room blocks: blocked rooms reduce availability (FR-3.6); overlaps are refused, with the
 * database exclusion constraint as the backstop (rule 8); blocks are released, never deleted.
 */
class RoomBlockTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private RoomType $type;

    /**
     * @var list<Room>
     */
    private array $rooms;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00:00', 'UTC'));
        $this->manager = $this->actingAsStaff(Role::Manager);
        $this->type = RoomType::factory()->for($this->manager->hotel)->create();
        $this->rooms = Room::factory()->for($this->type)->count(3)->sequence(['number' => '101'], ['number' => '102'], ['number' => '103'])->create()->all();
    }

    /**
     * @return array<string, int> night => available
     */
    private function available(string $from, string $to): array
    {
        $grid = app(AvailabilityService::class)->forRange(CarbonImmutable::parse($from), CarbonImmutable::parse($to), [$this->type->id]);

        return array_map(fn (array $cell): int => $cell['available'], $grid[$this->type->id]);
    }

    public function test_blocking_rooms_lowers_availability_for_exactly_those_nights(): void
    {
        Event::fake([AvailabilityChanged::class]);

        $this->post('/admin/room-blocks', [
            'room_ids' => [$this->rooms[0]->id, $this->rooms[1]->id],
            'first_night' => '2026-10-10', 'last_night' => '2026-10-12', 'reason' => 'Bathroom repair',
        ])->assertRedirect('/admin/room-blocks')->assertSessionHas('success');

        $block = RoomBlock::query()->sole();
        $this->assertSame($this->manager->id, $block->created_by);
        $this->assertSame(2, RoomAssignment::query()->where('room_block_id', $block->id)->count());

        $this->assertSame(
            ['2026-10-09' => 3, '2026-10-10' => 1, '2026-10-11' => 1, '2026-10-12' => 1, '2026-10-13' => 3],
            $this->available('2026-10-09', '2026-10-13'),
        );

        $log = ActivityLog::query()->where('event', 'room_block.created')->sole();
        $this->assertSame(['101', '102'], $log->new_values['rooms']);
        $this->assertSame($this->manager->id, $log->user_id);

        Event::assertDispatched(AvailabilityChanged::class, fn (AvailabilityChanged $event): bool => $event->roomTypeIds === [$this->type->id]
            && $event->from === '2026-10-10' && $event->to === '2026-10-12' && $event->reason === 'room_blocked');
    }

    public function test_an_overlapping_block_is_refused_with_the_room_numbers(): void
    {
        $this->post('/admin/room-blocks', ['room_ids' => [$this->rooms[0]->id], 'first_night' => '2026-10-10', 'last_night' => '2026-10-12', 'reason' => 'Paint']);

        $this->from('/admin/room-blocks/create')->post('/admin/room-blocks', [
            'room_ids' => [$this->rooms[0]->id, $this->rooms[2]->id], 'first_night' => '2026-10-12', 'last_night' => '2026-10-14', 'reason' => 'Carpet',
        ])->assertSessionHasErrors(['room_ids' => __('room_blocks.errors.overlap', ['rooms' => '101'])]);

        $this->assertSame(1, RoomBlock::query()->count());

        // Back to back is fine: the first block's last night is the 12th.
        $this->post('/admin/room-blocks', ['room_ids' => [$this->rooms[0]->id], 'first_night' => '2026-10-13', 'last_night' => '2026-10-14', 'reason' => 'Carpet'])
            ->assertSessionHasNoErrors();
    }

    public function test_the_database_refuses_overlapping_stays_in_one_room_even_without_the_application(): void
    {
        $this->post('/admin/room-blocks', ['room_ids' => [$this->rooms[0]->id], 'first_night' => '2026-10-10', 'last_night' => '2026-10-12', 'reason' => 'Paint']);
        $block = RoomBlock::query()->sole();

        try {
            DB::transaction(fn () => DB::table('room_assignments')->insert([
                'hotel_id' => $this->manager->hotel_id, 'room_id' => $this->rooms[0]->id, 'kind' => 'block',
                'room_block_id' => $block->id, 'stay' => '[2026-10-11,2026-10-12)', 'created_at' => now(), 'updated_at' => now(),
            ]));
            $this->fail('An overlapping assignment was stored.');
        } catch (QueryException $e) {
            $this->assertSame('23P01', $e->getCode());
        }

        $this->assertSame(1, RoomAssignment::query()->count(), 'the outer transaction is still usable');
    }

    public function test_releasing_a_block_gives_the_rooms_back_and_keeps_the_history(): void
    {
        $this->post('/admin/room-blocks', ['room_ids' => [$this->rooms[0]->id], 'first_night' => '2026-10-10', 'last_night' => '2026-10-10', 'reason' => 'Paint']);
        $block = RoomBlock::query()->sole();

        $this->from('/admin/room-blocks')->patch("/admin/room-blocks/{$block->id}/release", ['release_reason' => 'Finished early'])
            ->assertRedirect('/admin/room-blocks')
            ->assertSessionHas('success');

        $this->assertNotNull($block->fresh()->released_at);
        $this->assertSame('Finished early', $block->fresh()->release_reason);
        $this->assertNotNull(RoomAssignment::query()->sole()->released_at);
        $this->assertSame(['2026-10-10' => 3], $this->available('2026-10-10', '2026-10-10'));
        $this->assertTrue(ActivityLog::query()->where('event', 'room_block.released')->where('subject_id', $block->id)->exists());

        $this->from('/admin/room-blocks')->patch("/admin/room-blocks/{$block->id}/release")->assertSessionHas('error', __('room_blocks.errors.already_released'));

        // The room can be blocked again for the same night.
        $this->post('/admin/room-blocks', ['room_ids' => [$this->rooms[0]->id], 'first_night' => '2026-10-10', 'last_night' => '2026-10-10', 'reason' => 'Paint again'])
            ->assertSessionHasNoErrors();
    }

    public function test_block_dates_rooms_and_reason_are_validated(): void
    {
        $inactive = Room::factory()->for($this->type)->inactive()->create();
        $foreign = $this->inAnotherHotel(fn (Hotel $hotel) => Room::factory()->for(RoomType::factory()->for($hotel))->create());
        $base = ['room_ids' => [$this->rooms[0]->id], 'first_night' => '2026-10-10', 'last_night' => '2026-10-11', 'reason' => 'Paint'];

        $cases = [
            'first_night' => ['first_night' => '2026-09-30'],
            'last_night' => ['last_night' => '2026-10-09'],
            'reason' => ['reason' => '   '],
            'room_ids' => ['room_ids' => []],
            'room_ids.0' => ['room_ids' => [$inactive->id]],
        ];

        foreach ($cases as $field => $override) {
            $this->from('/admin/room-blocks/create')->post('/admin/room-blocks', [...$base, ...$override])->assertSessionHasErrors($field);
        }

        $this->from('/admin/room-blocks/create')->post('/admin/room-blocks', [...$base, 'room_ids' => [$foreign->id]])->assertSessionHasErrors('room_ids.0');
        $this->from('/admin/room-blocks/create')->post('/admin/room-blocks', [...$base, 'last_night' => '2028-10-01'])->assertSessionHasErrors('last_night');
        $this->assertSame(0, RoomBlock::query()->count());
    }

    public function test_the_list_shows_current_blocks_by_default(): void
    {
        $this->post('/admin/room-blocks', ['room_ids' => [$this->rooms[0]->id], 'first_night' => '2026-10-10', 'last_night' => '2026-10-10', 'reason' => 'Current']);
        $this->post('/admin/room-blocks', ['room_ids' => [$this->rooms[1]->id], 'first_night' => '2026-10-10', 'last_night' => '2026-10-10', 'reason' => 'Released']);
        $this->patch('/admin/room-blocks/'.RoomBlock::query()->where('reason', 'Released')->value('id').'/release');

        $this->get('/admin/room-blocks')->assertInertia(fn (Assert $page) => $page
            ->component('RoomBlocks/Index')
            ->has('blocks.data', 1)
            ->where('blocks.data.0.reason', 'Current')
            ->where('blocks.data.0.rooms', ['101']));

        $this->get('/admin/room-blocks?status=released')->assertInertia(fn (Assert $page) => $page->has('blocks.data', 1)->where('blocks.data.0.reason', 'Released'));
        $this->get('/admin/room-blocks?status=all')->assertInertia(fn (Assert $page) => $page->has('blocks.data', 2));

        $this->get("/admin/room-blocks/create?room_type_id={$this->type->id}&first_night=2026-10-20")->assertInertia(fn (Assert $page) => $page
            ->component('RoomBlocks/Create')
            ->where('defaults.first_night', '2026-10-20')
            ->where('horizon.last', '2028-09-29')
            ->has('roomGroups.0.rooms', 3));
    }

    public function test_only_room_managers_block_rooms(): void
    {
        $receptionist = $this->actingAsStaff(Role::Receptionist, [], $this->manager->hotel);

        $this->get('/admin/room-blocks')->assertForbidden();
        $this->post('/admin/room-blocks', ['room_ids' => [$this->rooms[0]->id], 'first_night' => '2026-10-10', 'last_night' => '2026-10-10', 'reason' => 'X'])->assertForbidden();
        $this->assertSame(0, RoomBlock::query()->count());
        $this->assertNotNull($receptionist);
    }
}
