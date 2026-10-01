<?php

namespace Tests\Feature\FrontDesk;

use App\Enums\Role;
use App\Models\BookingRoom;
use App\Models\Hotel;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\Bookings\StayService;
use App\Services\Inventory\RoomBlockService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\MakesBookings;
use Tests\TestCase;

/**
 * FR-4.12 room chart: rooms × days with stays, blocks and booked rooms without a room; moves use
 * the same checked actions as the booking page.
 */
class RoomChartTest extends TestCase
{
    use MakesBookings;
    use RefreshDatabase;

    private User $receptionist;

    private Hotel $hotel;

    public function test_the_chart_shows_rooms_stays_blocks_and_rooms_without_a_room(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'UTC'));
        $this->receptionist = $this->actingAsStaff(Role::Receptionist);
        $this->hotel = $this->receptionist->hotel;
        $family = RoomType::factory()->for($this->hotel)->create(['name' => 'Family', 'code' => 'FAM', 'sort_order' => 2]);
        $double = RoomType::factory()->for($this->hotel)->create(['name' => 'Double', 'code' => 'DBL', 'sort_order' => 1]);
        $roomFamily = Room::factory()->for($family)->create(['number' => '201']);
        $room102 = Room::factory()->for($double)->create(['number' => '102']);
        $room101 = Room::factory()->for($double)->create(['number' => '101']);
        Room::factory()->for($double)->inactive()->create(['number' => '199']);
        $plan = $this->inHotel($this->hotel, fn () => RatePlan::factory()->for($double)->create(['base_price' => '150000.00']));

        $assigned = $this->book($this->hotel, [$this->roomLine($plan, '2026-12-03', '2026-12-12')], ['guest' => ['first_name' => 'Amina', 'last_name' => 'Juma']]);
        $this->inHotel($this->hotel, fn () => app(StayService::class)->assign(BookingRoom::query()->where('booking_id', $assigned->id)->sole(), $room101, $this->receptionist));
        $waiting = $this->book($this->hotel, [$this->roomLine($plan, '2026-12-05', '2026-12-07')]);
        $this->inHotel($this->hotel, fn () => app(RoomBlockService::class)->block([$room102->id], CarbonImmutable::parse('2026-12-04'), CarbonImmutable::parse('2026-12-04'), 'Leak', null, $this->receptionist));
        $this->book($this->hotel, [$this->roomLine($plan, '2026-12-20', '2026-12-21')]);

        $segments = [];
        $this->get('/admin/room-chart?from=2026-12-02&days=7')->assertOk()->assertInertia(function (Assert $page) use (&$segments): void {
            $page->component('RoomChart/Index');
            $segments = collect($page->toArray()['props']['segments'])->keyBy('kind');
        });
        $this->assertSame([$room101->id, '2026-12-03', '2026-12-12', 'Amina Juma', 'confirmed'], [$segments['booking']['room_id'], $segments['booking']['start'], $segments['booking']['end'], $segments['booking']['booking']['guest'], $segments['booking']['booking']['status']]);
        $this->assertSame([$room102->id, '2026-12-04', '2026-12-05', 'Leak'], [$segments['block']['room_id'], $segments['block']['start'], $segments['block']['end'], $segments['block']['block']['reason']]);

        $this->get('/admin/room-chart?from=2026-12-02&days=7')->assertInertia(fn (Assert $page) => $page
            ->where('range.dates', ['2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05', '2026-12-06', '2026-12-07', '2026-12-08'])
            ->where('rooms', fn ($rooms): bool => collect($rooms)->pluck('number')->all() === ['101', '102', '201'])
            ->has('segments', 2)
            ->has('unassigned', 1)
            ->where('unassigned.0.booking.number', $waiting->number)
            ->where('unassigned.0.type_id', $double->id)
            ->where('can', ['assign' => true, 'move' => true]));

        $this->get('/admin/room-chart?days=99')->assertInertia(fn (Assert $page) => $page->where('range.from', '2026-12-02')->where('range.days', 14));
        $this->assertNotNull($roomFamily);
    }

    public function test_only_staff_who_see_bookings_open_the_chart(): void
    {
        $this->actingAsStaff(Role::Accountant);
        $this->get('/admin/room-chart')->assertOk()->assertInertia(fn (Assert $page) => $page->where('can', ['assign' => false, 'move' => false]));

        $this->actingAsStaff(Role::Housekeeping);
        $this->get('/admin/room-chart')->assertForbidden();
    }
}
