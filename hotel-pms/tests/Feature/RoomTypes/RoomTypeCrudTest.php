<?php

namespace Tests\Feature\RoomTypes;

use App\Enums\Role;
use App\Events\RoomTypeChanged;
use App\Models\ActivityLog;
use App\Models\Hotel;
use App\Models\RatePlan;
use App\Models\RatePlanOccupancyOption;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * FR-2.2 room types (the sample CRUD): Admin and Manager, per-hotel uniqueness, activity log.
 */
class RoomTypeCrudTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Standard Double',
            'code' => 'dbl',
            'description' => 'Garden view',
            'max_adults' => 2,
            'max_children' => 1,
            'max_infants' => 1,
            'bed_setup' => '1 double bed',
            'sort_order' => 1,
            'is_active' => true,
            ...$overrides,
        ];
    }

    public function test_the_index_shows_a_flat_paginator_filters_and_page_size(): void
    {
        $manager = $this->actingAsStaff(Role::Manager);
        RoomType::factory()->for($manager->hotel)->create(['name' => 'Garden Suite', 'code' => 'GSU']);
        RoomType::factory()->for($manager->hotel)->create(['name' => 'Twin Room', 'code' => 'TWN', 'is_active' => false]);

        $this->get('/admin/room-types?per_page=25')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('RoomTypes/Index')
            ->has('roomTypes.data', 2)
            ->where('roomTypes.per_page', 25)
            ->where('roomTypes.total', 2)
            ->where('filters.per_page', '25')
            ->where('perPage.value', '25'));

        $this->get('/admin/room-types?search=garden')->assertInertia(fn (Assert $page) => $page
            ->has('roomTypes.data', 1)
            ->where('roomTypes.data.0.code', 'GSU'));

        $this->get('/admin/room-types?status=inactive')->assertInertia(fn (Assert $page) => $page
            ->has('roomTypes.data', 1)
            ->where('roomTypes.data.0.is_active', false));

        $this->get('/admin/room-types?search=50%25')->assertOk()->assertInertia(fn (Assert $page) => $page->has('roomTypes.data', 0));
        $this->get('/admin/room-types?sort=channex_room_type_id&dir=asc')->assertOk();
    }

    public function test_a_room_type_can_be_created_and_is_logged(): void
    {
        Event::fake([RoomTypeChanged::class]);
        $admin = $this->actingAsStaff(Role::Admin);

        $this->post('/admin/room-types', $this->payload())
            ->assertRedirect('/admin/room-types')
            ->assertSessionHas('success', __('flash.room_type_created', ['name' => 'Standard Double']));

        $roomType = RoomType::query()->sole();
        $this->assertSame('DBL', $roomType->code);
        $this->assertSame($admin->hotel_id, $roomType->hotel_id);
        $this->assertNull($roomType->channex_room_type_id);
        Event::assertDispatched(RoomTypeChanged::class, fn (RoomTypeChanged $event): bool => $event->action === 'created');

        $log = ActivityLog::query()->where('event', 'room_type.created')->sole();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('Standard Double (DBL)', $log->subject_label);
    }

    public function test_validation(): void
    {
        $manager = $this->actingAsStaff(Role::Manager);
        RoomType::factory()->for($manager->hotel)->create(['name' => 'Standard Double', 'code' => 'DBL']);

        $cases = [
            'code' => ['code' => 'DB L'],
            'max_adults' => ['max_adults' => 0],
            'max_children' => ['max_children' => 19],
            'max_infants' => ['max_infants' => -1],
            'name' => ['name' => ''],
        ];

        foreach ($cases as $field => $override) {
            $this->from('/admin/room-types/create')->post('/admin/room-types', $this->payload(['name' => 'Other', 'code' => 'OTH', ...$override]))
                ->assertSessionHasErrors($field);
        }

        $this->from('/admin/room-types/create')->post('/admin/room-types', $this->payload(['name' => 'STANDARD DOUBLE', 'code' => 'NEW']))
            ->assertSessionHasErrors('name');
        $this->from('/admin/room-types/create')->post('/admin/room-types', $this->payload(['name' => 'New', 'code' => 'dbl']))
            ->assertSessionHasErrors('code');
    }

    public function test_the_same_code_may_exist_in_another_hotel(): void
    {
        $other = Hotel::factory()->create();
        RoomType::factory()->for($other)->create(['code' => 'DBL', 'name' => 'Standard Double']);
        $this->actingAsStaff(Role::Admin);

        $this->post('/admin/room-types', $this->payload())->assertSessionHasNoErrors()->assertRedirect('/admin/room-types');
    }

    public function test_a_room_type_can_be_updated_with_a_logged_diff(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);
        $roomType = RoomType::factory()->for($admin->hotel)->create(['name' => 'Standard Double', 'code' => 'DBL', 'max_adults' => 2]);

        $this->get("/admin/room-types/{$roomType->id}/edit")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('RoomTypes/Edit')
            ->where('roomType.code', 'DBL')
            ->where('deleteBlockedReason', null)
            ->where('limits.max_adults.max', 18));

        $this->put("/admin/room-types/{$roomType->id}", $this->payload(['name' => 'Standard Double', 'code' => 'DBL', 'max_adults' => 3]))
            ->assertRedirect('/admin/room-types');

        $this->assertSame(3, $roomType->fresh()->max_adults);
        $log = ActivityLog::query()->where('event', 'room_type.updated')->sole();
        $this->assertSame(['max_adults' => 2], array_intersect_key($log->old_values, ['max_adults' => 0]));
        $this->assertSame(3, $log->new_values['max_adults']);
    }

    public function test_a_room_type_can_be_deleted_unless_mapped_to_channex(): void
    {
        $manager = $this->actingAsStaff(Role::Manager);
        $plain = RoomType::factory()->for($manager->hotel)->create();
        $mapped = RoomType::factory()->for($manager->hotel)->create();
        $mapped->forceFill(['channex_room_type_id' => '994d1375-dbbd-4072-8724-b2ab32ce781b'])->save();

        $this->delete("/admin/room-types/{$plain->id}")->assertRedirect('/admin/room-types');
        $this->assertModelMissing($plain);
        $this->assertTrue(ActivityLog::query()->where('event', 'room_type.deleted')->where('subject_id', $plain->id)->exists());

        $this->from('/admin/room-types')->delete("/admin/room-types/{$mapped->id}")
            ->assertSessionHas('error', __('room_types.errors.mapped'));
        $this->assertModelExists($mapped);
    }

    public function test_rooms_rate_plans_and_occupancy_prices_protect_a_room_type(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);
        $withRoom = RoomType::factory()->for($admin->hotel)->create();
        Room::factory()->for($withRoom)->create();
        $withPlan = RoomType::factory()->for($admin->hotel)->create(['max_adults' => 3]);
        $plan = RatePlan::factory()->for($withPlan)->create(['pricing_mode' => 'per_occupancy']);
        (new RatePlanOccupancyOption)->forceFill(['rate_plan_id' => $plan->id, 'adults' => 3, 'is_primary' => true])->save();

        $this->from('/admin/room-types')->delete("/admin/room-types/{$withRoom->id}")->assertSessionHas('error', __('room_types.errors.has_rooms'));
        $this->from('/admin/room-types')->delete("/admin/room-types/{$withPlan->id}")->assertSessionHas('error', __('room_types.errors.has_rate_plans'));

        $this->from("/admin/room-types/{$withPlan->id}/edit")
            ->put("/admin/room-types/{$withPlan->id}", $this->payload(['name' => 'X', 'code' => 'X', 'max_adults' => 2]))
            ->assertSessionHasErrors(['max_adults' => __('room_types.errors.max_adults_below_options', ['adults' => 3])]);

        $this->get('/admin/room-types')->assertInertia(fn (Assert $page) => $page->where('roomTypes.data', fn ($rows): bool => collect($rows)->firstWhere('id', $withRoom->id)['rooms_count'] === 1));
    }

    public function test_the_channex_id_cannot_be_mass_assigned(): void
    {
        $this->actingAsStaff(Role::Admin);

        $this->post('/admin/room-types', $this->payload(['channex_room_type_id' => '994d1375-dbbd-4072-8724-b2ab32ce781b', 'hotel_id' => 999]));

        $roomType = RoomType::query()->sole();
        $this->assertNull($roomType->channex_room_type_id);
        $this->assertNotSame(999, $roomType->hotel_id);
    }

    public function test_receptionists_and_housekeeping_are_refused_on_every_route(): void
    {
        foreach ([Role::Receptionist, Role::Housekeeping, Role::Accountant] as $role) {
            $user = $this->actingAsStaff($role);
            $roomType = RoomType::factory()->for($user->hotel)->create();

            $this->get('/admin/room-types')->assertForbidden();
            $this->get('/admin/room-types/create')->assertForbidden();
            $this->post('/admin/room-types', $this->payload())->assertForbidden();
            $this->get("/admin/room-types/{$roomType->id}/edit")->assertForbidden();
            $this->put("/admin/room-types/{$roomType->id}", $this->payload())->assertForbidden();
            $this->delete("/admin/room-types/{$roomType->id}")->assertForbidden();
            $this->assertModelExists($roomType);
        }
    }
}
