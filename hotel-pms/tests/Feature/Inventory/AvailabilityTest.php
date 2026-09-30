<?php

namespace Tests\Feature\Inventory;

use App\Enums\Role;
use App\Events\AvailabilityChanged;
use App\Models\Hotel;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\Inventory\AvailabilityService;
use App\Services\Inventory\InventoryTransaction;
use App\Services\Inventory\NoAvailability;
use App\Services\Inventory\RoomBlockService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Rule 1 / FR-3.6: availability = active rooms − blocked rooms (− booked rooms from M3), always
 * calculated; rule 8: an inventory change that oversells is refused and rolled back.
 */
class AvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date);
    }

    public function test_availability_counts_active_rooms_minus_active_blocks_per_type(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00:00', 'UTC'));
        $admin = $this->staff(Role::Admin);
        $hotel = $admin->hotel;
        $double = RoomType::factory()->for($hotel)->create();
        $twin = RoomType::factory()->for($hotel)->create();
        $empty = RoomType::factory()->for($hotel)->create();
        $doubles = Room::factory()->for($double)->count(3)->create();
        Room::factory()->for($double)->inactive()->create();
        Room::factory()->for($twin)->count(2)->create();
        Room::factory()->for(RoomType::factory()->for(Hotel::factory()))->count(5)->create();

        $grid = $this->inHotel($hotel, function () use ($admin, $doubles): array {
            $blocks = app(RoomBlockService::class);
            $blocks->block([$doubles[0]->id, $doubles[1]->id], $this->day('2026-10-05'), $this->day('2026-10-06'), 'Paint', null, $admin);
            $released = $blocks->block([$doubles[2]->id], $this->day('2026-10-05'), $this->day('2026-10-05'), 'Old', null, $admin);
            $blocks->release($released, null, $admin);

            return app(AvailabilityService::class)->forRange($this->day('2026-10-04'), $this->day('2026-10-07'));
        });

        $this->assertSame([$double->id, $twin->id, $empty->id], array_keys($grid));
        $this->assertSame(['capacity' => 3, 'blocked' => 0, 'booked' => 0, 'available' => 3], $grid[$double->id]['2026-10-04']);
        $this->assertSame(['capacity' => 3, 'blocked' => 2, 'booked' => 0, 'available' => 1], $grid[$double->id]['2026-10-05']);
        $this->assertSame(1, $grid[$double->id]['2026-10-06']['available']);
        $this->assertSame(3, $grid[$double->id]['2026-10-07']['available'], 'the day after the last night is free again');
        $this->assertSame(2, $grid[$twin->id]['2026-10-05']['available']);
        $this->assertSame(0, $grid[$empty->id]['2026-10-05']['capacity']);
    }

    public function test_a_blocked_room_that_is_deactivated_is_not_counted_twice(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00:00', 'UTC'));
        $admin = $this->staff(Role::Admin);
        $type = RoomType::factory()->for($admin->hotel)->create();
        [$first] = Room::factory()->for($type)->count(2)->create()->all();

        $available = $this->inHotel($admin->hotel, function () use ($admin, $first, $type): int {
            app(RoomBlockService::class)->block([$first->id], $this->day('2026-10-05'), $this->day('2026-10-05'), 'Paint', null, $admin);
            $first->update(['is_active' => false]);

            return app(AvailabilityService::class)->forRange($this->day('2026-10-05'), $this->day('2026-10-05'), [$type->id])[$type->id]['2026-10-05']['available'];
        });

        $this->assertSame(1, $available);
    }

    public function test_a_change_that_oversells_is_refused_and_rolled_back(): void
    {
        $hotel = Hotel::factory()->create();
        $type = RoomType::factory()->for($hotel)->create();
        $night = ['2026-10-05' => ['capacity' => 1, 'blocked' => 0, 'booked' => 0, 'available' => 0]];
        $oversold = ['2026-10-05' => ['capacity' => 1, 'blocked' => 0, 'booked' => 1, 'available' => -1]];

        $this->mock(AvailabilityService::class, fn (MockInterface $mock) => $mock->shouldReceive('forRange')->andReturn([$type->id => $night], [$type->id => $oversold]));
        Event::fake([AvailabilityChanged::class]);

        $this->inHotel($hotel, function () use ($type): void {
            try {
                app(InventoryTransaction::class)->run([$type->id], $this->day('2026-10-05'), $this->day('2026-10-05'), 'test', function () use ($type): void {
                    $type->update(['name' => 'Changed inside the refused transaction']);
                });
                $this->fail('An overselling change was accepted.');
            } catch (NoAvailability $e) {
                $this->assertSame([$type->id => ['2026-10-05']], $e->nights);
            }
        });

        $this->assertNotSame('Changed inside the refused transaction', $type->fresh()->name);
        Event::assertNotDispatched(AvailabilityChanged::class);
    }

    public function test_a_change_that_does_not_make_an_existing_overbooking_worse_is_allowed(): void
    {
        $hotel = Hotel::factory()->create();
        $type = RoomType::factory()->for($hotel)->create();
        $alreadyOversold = ['2026-10-05' => ['capacity' => 1, 'blocked' => 0, 'booked' => 2, 'available' => -1]];

        $this->mock(AvailabilityService::class, fn (MockInterface $mock) => $mock->shouldReceive('forRange')->andReturn([$type->id => $alreadyOversold]));
        Event::fake([AvailabilityChanged::class]);

        $result = $this->inHotel($hotel, fn () => app(InventoryTransaction::class)->run([$type->id, $type->id], $this->day('2026-10-05'), $this->day('2026-10-05'), 'test', fn (): string => 'done'));

        $this->assertSame('done', $result);
        Event::assertDispatched(AvailabilityChanged::class, fn (AvailabilityChanged $event): bool => $event->roomTypeIds === [$type->id] && $event->hotelId === $hotel->id);
    }
}
