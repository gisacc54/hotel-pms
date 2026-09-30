<?php

namespace Tests\Feature\Rooms;

use App\Enums\Role;
use App\Events\AvailabilityChanged;
use App\Models\ActivityLog;
use App\Models\Hotel;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\Inventory\RoomBlockService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * FR-2.3 rooms: Admin and Manager; numbers unique per hotel; availability changes are announced
 * for Channex (FR-3.7 groundwork); rooms with history are deactivated, not deleted.
 */
class RoomManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_index_lists_this_hotels_rooms_with_filters(): void
    {
        $manager = $this->actingAsStaff(Role::Manager);
        $double = RoomType::factory()->for($manager->hotel)->create(['name' => 'Double', 'code' => 'DBL']);
        $twin = RoomType::factory()->for($manager->hotel)->create(['name' => 'Twin', 'code' => 'TWN']);
        Room::factory()->for($double)->create(['number' => '101', 'floor' => '1']);
        Room::factory()->for($twin)->create(['number' => '201', 'is_active' => false]);
        $this->inAnotherHotel(fn (Hotel $hotel) => Room::factory()->for(RoomType::factory()->for($hotel))->create(['number' => '999']));

        $this->get('/admin/rooms')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Rooms/Index')
            ->has('rooms.data', 2)
            ->where('rooms.data.0.number', '101')
            ->where('rooms.data.0.room_type.code', 'DBL')
            ->has('roomTypeOptions', 2));

        $this->get("/admin/rooms?room_type_id={$twin->id}")->assertInertia(fn (Assert $page) => $page->has('rooms.data', 1)->where('rooms.data.0.number', '201'));
        $this->get('/admin/rooms?status=active')->assertInertia(fn (Assert $page) => $page->has('rooms.data', 1));
        $this->get('/admin/rooms?search=20')->assertInertia(fn (Assert $page) => $page->has('rooms.data', 1));
    }

    public function test_one_room_can_be_added_and_availability_is_announced(): void
    {
        Event::fake([AvailabilityChanged::class]);
        $admin = $this->actingAsStaff(Role::Admin);
        $type = RoomType::factory()->for($admin->hotel)->create();

        $this->post('/admin/rooms', ['number' => ' 101 ', 'room_type_id' => $type->id, 'floor' => '1', 'is_active' => true])
            ->assertRedirect('/admin/rooms')
            ->assertSessionHas('success', __('flash.room_created', ['number' => '101']));

        $room = Room::query()->sole();
        $this->assertSame('101', $room->number);
        $this->assertSame($admin->hotel_id, $room->hotel_id);
        $this->assertTrue(ActivityLog::query()->where('event', 'room.created')->where('subject_id', $room->id)->exists());

        Event::assertDispatched(AvailabilityChanged::class, fn (AvailabilityChanged $event): bool => $event->roomTypeIds === [$type->id]
            && $event->from === CarbonImmutable::now('Africa/Dar_es_Salaam')->toDateString()
            && $event->reason === 'room_created');
    }

    public function test_a_number_range_adds_many_rooms_at_once(): void
    {
        $admin = $this->actingAsStaff(Role::Manager);
        $type = RoomType::factory()->for($admin->hotel)->create();

        $this->post('/admin/rooms/range', ['room_type_id' => $type->id, 'first_number' => 101, 'last_number' => 120, 'floor' => '1'])
            ->assertRedirect("/admin/rooms?room_type_id={$type->id}")
            ->assertSessionHas('success', trans_choice('flash.rooms_created', 20, ['count' => 20]));

        $this->assertSame(20, Room::query()->where('room_type_id', $type->id)->count());
        $this->assertSame(['101', '102'], Room::query()->orderBy('sort_order')->limit(2)->pluck('number')->all());

        $this->from('/admin/rooms/create')->post('/admin/rooms/range', ['room_type_id' => $type->id, 'first_number' => 119, 'last_number' => 125])
            ->assertSessionHasErrors(['first_number' => __('rooms.errors.numbers_taken', ['numbers' => '119, 120'])]);
        $this->from('/admin/rooms/create')->post('/admin/rooms/range', ['room_type_id' => $type->id, 'first_number' => 5, 'last_number' => 4])
            ->assertSessionHasErrors('last_number');
        $this->from('/admin/rooms/create')->post('/admin/rooms/range', ['room_type_id' => $type->id, 'first_number' => 1, 'last_number' => 201])
            ->assertSessionHasErrors('last_number');
        $this->assertSame(20, Room::query()->count());

        $this->post('/admin/rooms/range', ['room_type_id' => $type->id, 'prefix' => 'A-', 'first_number' => 1, 'last_number' => 3])->assertSessionHasNoErrors();
        $this->assertTrue(Room::query()->where('number', 'a-2')->exists(), 'numbers compare case-insensitively');
    }

    public function test_numbers_are_unique_per_hotel_and_types_must_be_this_hotels(): void
    {
        $other = RoomType::factory()->for(Hotel::factory())->create();
        Room::factory()->for($other)->create(['number' => '101']);
        $admin = $this->actingAsStaff(Role::Admin);
        $type = RoomType::factory()->for($admin->hotel)->create();

        $this->post('/admin/rooms', ['number' => '101', 'room_type_id' => $type->id])->assertSessionHasNoErrors();
        $this->from('/admin/rooms/create')->post('/admin/rooms', ['number' => '101', 'room_type_id' => $type->id])->assertSessionHasErrors('number');
        $this->from('/admin/rooms/create')->post('/admin/rooms', ['number' => '102', 'room_type_id' => $other->id])->assertSessionHasErrors('room_type_id');
        $this->from('/admin/rooms/create')->post('/admin/rooms', ['number' => '<b>', 'room_type_id' => $type->id])->assertSessionHasErrors('number');
    }

    public function test_only_retyping_or_deactivating_announces_an_availability_change(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);
        $double = RoomType::factory()->for($admin->hotel)->create();
        $twin = RoomType::factory()->for($admin->hotel)->create();
        $room = Room::factory()->for($double)->create(['number' => '101']);
        Event::fake([AvailabilityChanged::class]);

        $this->put("/admin/rooms/{$room->id}", ['number' => '101', 'room_type_id' => $double->id, 'floor' => '2'])->assertRedirect('/admin/rooms');
        Event::assertNotDispatched(AvailabilityChanged::class);

        $this->put("/admin/rooms/{$room->id}", ['number' => '101', 'room_type_id' => $twin->id, 'floor' => '2'])->assertRedirect('/admin/rooms');
        Event::assertDispatched(AvailabilityChanged::class, fn (AvailabilityChanged $event): bool => $event->roomTypeIds === [min($double->id, $twin->id), max($double->id, $twin->id)]);

        $this->put("/admin/rooms/{$room->id}", ['number' => '101', 'room_type_id' => $twin->id, 'is_active' => false])->assertRedirect('/admin/rooms');
        $this->assertFalse($room->fresh()->is_active);
        Event::assertDispatchedTimes(AvailabilityChanged::class, 2);
    }

    public function test_a_room_with_history_is_kept(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);
        $type = RoomType::factory()->for($admin->hotel)->create();
        [$unused, $blocked] = Room::factory()->for($type)->count(2)->create();
        $tomorrow = CarbonImmutable::now('Africa/Dar_es_Salaam')->startOfDay()->addDay();
        app(RoomBlockService::class)->block([$blocked->id], $tomorrow, $tomorrow, 'Paint', null, $admin);

        $this->delete("/admin/rooms/{$unused->id}")->assertRedirect('/admin/rooms');
        $this->assertModelMissing($unused);

        $this->from('/admin/rooms')->delete("/admin/rooms/{$blocked->id}")->assertSessionHas('error', __('rooms.errors.used'));
        $this->assertModelExists($blocked);

        $this->get("/admin/rooms/{$blocked->id}/edit")->assertInertia(fn (Assert $page) => $page->where('deleteBlockedReason', __('rooms.errors.used')));
    }

    public function test_other_hotels_rooms_are_invisible_and_other_roles_are_refused(): void
    {
        $theirs = Room::factory()->for(RoomType::factory()->for(Hotel::factory()))->create();
        $this->actingAsStaff(Role::Admin);

        $this->get("/admin/rooms/{$theirs->id}/edit")->assertNotFound();
        $this->delete("/admin/rooms/{$theirs->id}")->assertNotFound();

        foreach ([Role::Receptionist, Role::Housekeeping, Role::Accountant] as $role) {
            $user = $this->actingAsStaff($role);
            $room = Room::factory()->for(RoomType::factory()->for($user->hotel))->create();

            $this->get('/admin/rooms')->assertForbidden();
            $this->post('/admin/rooms', ['number' => '1', 'room_type_id' => $room->room_type_id])->assertForbidden();
            $this->post('/admin/rooms/range', ['room_type_id' => $room->room_type_id, 'first_number' => 1, 'last_number' => 2])->assertForbidden();
            $this->put("/admin/rooms/{$room->id}", ['number' => 'X', 'room_type_id' => $room->room_type_id])->assertForbidden();
            $this->delete("/admin/rooms/{$room->id}")->assertForbidden();
            $this->assertModelExists($room);
        }
    }
}
