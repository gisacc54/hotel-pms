<?php

namespace Tests\Feature\HotelScoping;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Hotel;
use App\Models\RoomType;
use App\Support\Hotel\CrossHotelWrite;
use App\Support\Hotel\CurrentHotel;
use App\Support\Hotel\MissingHotelContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\Fixtures\Jobs\RecordsHotelContext;
use Tests\TestCase;

/**
 * Rule 2: every query is scoped to the current hotel, fail-closed, and records of another hotel are
 * invisible (404) even to its admins.
 */
class HotelIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_sees_and_touches_only_their_own_hotel(): void
    {
        $hotelB = Hotel::factory()->create();
        $theirs = RoomType::factory()->for($hotelB)->create(['code' => 'DBL', 'name' => 'Double']);
        RoomType::factory()->for($hotelB)->create(['code' => 'SEC', 'name' => 'Secret Suite']);

        $admin = $this->actingAsStaff(Role::Admin);
        $ours = RoomType::factory()->for($admin->hotel)->create(['code' => 'DBL', 'name' => 'Double']);

        $this->get('/admin/room-types')->assertInertia(fn (Assert $page) => $page
            ->has('roomTypes.data', 1)
            ->where('roomTypes.data.0.id', $ours->id));

        $this->get("/admin/room-types/{$theirs->id}/edit")->assertNotFound();
        $this->put("/admin/room-types/{$theirs->id}", ['name' => 'Hijack', 'code' => 'HJK', 'max_adults' => 1, 'max_children' => 0])->assertNotFound();
        $this->delete("/admin/room-types/{$theirs->id}")->assertNotFound();

        $this->assertSame('Double', $this->inHotel($hotelB, fn () => RoomType::query()->find($theirs->id)?->name));

        $this->get('/admin/activity-log')->assertInertia(fn (Assert $page) => $page
            ->where('entries.data', fn ($entries): bool => collect($entries)->pluck('subject_label')->doesntContain('Secret Suite (SEC)')));

        // The scope wins even over an explicit filter for the other hotel.
        $this->assertSame(0, ActivityLog::query()->where('hotel_id', $hotelB->id)->count());
    }

    public function test_hotel_scoped_queries_fail_closed_without_a_hotel(): void
    {
        RoomType::factory()->create();

        $this->expectException(MissingHotelContext::class);

        RoomType::query()->count();
    }

    public function test_in_hotel_sees_only_that_hotel(): void
    {
        $hotelA = Hotel::factory()->create();
        $hotelB = Hotel::factory()->create();
        RoomType::factory()->for($hotelA)->count(2)->create();
        RoomType::factory()->for($hotelB)->create();

        $this->assertSame(2, $this->inHotel($hotelA, fn () => RoomType::query()->count()));
        $this->assertSame(1, $this->inHotel($hotelB, fn () => RoomType::query()->count()));
        $this->assertFalse(app(CurrentHotel::class)->check());
    }

    public function test_creating_for_another_hotel_or_moving_a_record_is_refused(): void
    {
        $hotelA = Hotel::factory()->create();
        $hotelB = Hotel::factory()->create();

        $this->inHotel($hotelA, function () use ($hotelB): void {
            $this->expectException(CrossHotelWrite::class);

            $roomType = new RoomType(['name' => 'X', 'code' => 'X', 'max_adults' => 1, 'max_children' => 0]);
            $roomType->forceFill(['hotel_id' => $hotelB->id])->save();
        });
    }

    public function test_hotel_id_cannot_change(): void
    {
        $hotelA = Hotel::factory()->create();
        $hotelB = Hotel::factory()->create();
        $roomType = RoomType::factory()->for($hotelA)->create();

        $this->expectException(LogicException::class);

        $this->inHotel($hotelA, fn () => $roomType->forceFill(['hotel_id' => $hotelB->id])->save());
    }

    public function test_the_hotel_context_resets_between_scoped_lifetimes(): void
    {
        $hotel = Hotel::factory()->create();
        app(CurrentHotel::class)->set($hotel);

        app()->forgetScopedInstances();

        $this->assertFalse(app(CurrentHotel::class)->check());
    }

    public function test_queued_jobs_run_for_the_hotel_they_were_dispatched_for(): void
    {
        config(['queue.default' => 'database']);
        $hotel = Hotel::factory()->create();

        // A block body: a returned PendingDispatch would only push the job after run() restored the context.
        $this->inHotel($hotel, function (): void {
            RecordsHotelContext::dispatch();
        });

        $payload = json_decode((string) DB::table('jobs')->value('payload'), true);
        $this->assertSame($hotel->id, $payload['hotel_id']);

        // A worker process starts with no hotel; the payload restores it before the job runs.
        $this->assertFalse(app(CurrentHotel::class)->check());
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true])->assertSuccessful();

        $this->assertSame($hotel->id, Cache::get('recorded_hotel_id'));
    }
}
