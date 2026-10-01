<?php

namespace Tests\Feature\Acceptance;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\GuestDocument;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomType;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * PRD §9 acceptance (Milestone 3): "a receptionist checks in a guest with an existing booking and
 * records the passport in under 3 minutes; the room shows occupied on the dashboard and the room
 * chart" — through the same requests the screens send: the booking made by phone, Today's
 * arrival list, the check-in form (one submit) and the two views.
 */
class FrontDeskAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_receptionist_checks_in_a_guest_with_a_passport_and_the_room_shows_occupied(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:30:00', 'UTC'));
        $receptionist = $this->actingAsStaff(Role::Receptionist);
        $type = RoomType::factory()->for($receptionist->hotel)->create(['name' => 'Double', 'code' => 'DBL']);
        $room = Room::factory()->for($type)->create(['number' => '204']);
        Room::factory()->for($type)->dirty()->create(['number' => '205']);
        $plan = $this->inHotel($receptionist->hotel, fn () => RatePlan::factory()->for($type)->create(['name' => 'Bed & breakfast', 'base_price' => '180000.00']));

        // The booking was made earlier by phone.
        $this->post('/admin/bookings', [
            'source' => 'phone',
            'guest' => ['first_name' => 'Grace', 'last_name' => 'Mwakyusa', 'phone' => '+255 754 000 111'],
            'rooms' => [['room_type_id' => $type->id, 'rate_plan_id' => $plan->id, 'arrival' => '2026-12-03', 'departure' => '2026-12-06', 'adults' => 2, 'children' => 0]],
        ])->assertSessionHasNoErrors();
        $booking = Booking::query()->sole();

        // Today lists the arrival; the check-in form suggests the clean room.
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('today.arrivals.0.number', $booking->number)
            ->where('today.occupancy.sold', 1));
        $this->get("/admin/bookings/{$booking->id}/check-in")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('rooms.0.suggested_room_id', $room->id));

        // One submit: details confirmed, passport recorded and checked, room given.
        $this->post("/admin/bookings/{$booking->id}/check-in", [
            'guest' => ['first_name' => 'Grace', 'last_name' => 'Mwakyusa', 'phone' => '+255 754 000 111', 'nationality' => 'TZ', 'date_of_birth' => '1988-02-14'],
            'document' => ['type' => 'passport', 'number' => 'TAE123456', 'issuing_country' => 'TZ', 'expiry_date' => '2032-05-31', 'verified' => true],
            'rooms' => [BookingRoom::query()->value('id') => $room->id],
        ])->assertRedirect("/admin/bookings/{$booking->id}")->assertSessionHas('success');

        $this->assertSame('checked_in', $booking->fresh()->status->value);
        $passport = GuestDocument::query()->sole();
        $this->assertSame(['passport', 'TAE123456', '•••• 3456'], [$passport->type->value, $passport->number, $passport->masked()]);
        $this->assertNotNull($passport->verified_at);
        $this->assertStringNotContainsString('TAE123456', (string) DB::table('guest_documents')->value('number'), 'stored encrypted');
        $this->assertTrue(ActivityLog::query()->where('event', 'booking.checked_in')->where('user_id', $receptionist->id)->exists());

        // The room shows occupied on Today …
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('today.counts.arrivals_done', 1)
            ->where('today.counts.in_house', 1)
            ->where('today.in_house.0.rooms', [['type' => 'DBL', 'number' => '204']])
            ->where('today.occupancy', ['capacity' => 2, 'blocked' => 0, 'sold' => 1, 'free' => 1]));

        // … and on the room chart.
        $this->get('/admin/room-chart')->assertInertia(fn (Assert $page) => $page
            ->has('segments', 1)
            ->where('segments.0.room_id', $room->id)
            ->where('segments.0.start', '2026-12-03')
            ->where('segments.0.end', '2026-12-06')
            ->where('segments.0.booking.status', 'checked_in')
            ->where('segments.0.booking.guest', 'Grace Mwakyusa'));
    }
}
