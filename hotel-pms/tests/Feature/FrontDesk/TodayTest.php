<?php

namespace Tests\Feature\FrontDesk;

use App\Enums\Role;
use App\Http\Middleware\EnforceIdleTimeout;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\Folio;
use App\Models\Hotel;
use App\Models\PaymentMethod;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\Billing\PaymentService;
use App\Services\Bookings\StayService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\MakesBookings;
use Tests\TestCase;

/**
 * FR-5.1 Today: arrivals, departures, in-house guests and tonight's occupancy; rooms to clean with
 * Mark clean (FR-8.1); each part only for the roles that may see it.
 *
 * Today is Thu 3 Dec 2026 in the hotel. Double rooms 101, 102, 103; family room 201.
 */
class TodayTest extends TestCase
{
    use MakesBookings;
    use RefreshDatabase;

    private User $receptionist;

    private Hotel $hotel;

    private RatePlan $double;

    private RatePlan $family;

    /**
     * @var array<string, Room>
     */
    private array $rooms = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00', 'UTC'));
        $this->receptionist = $this->actingAsStaff(Role::Receptionist);
        $this->hotel = $this->receptionist->hotel;
        $doubleType = RoomType::factory()->for($this->hotel)->create(['name' => 'Double', 'code' => 'DBL', 'sort_order' => 1]);
        $familyType = RoomType::factory()->for($this->hotel)->create(['name' => 'Family', 'code' => 'FAM', 'sort_order' => 2, 'max_adults' => 4]);

        foreach (['101', '102', '103'] as $number) {
            $this->rooms[$number] = Room::factory()->for($doubleType)->create(['number' => $number]);
        }

        $this->rooms['201'] = Room::factory()->for($familyType)->create(['number' => '201']);
        [$this->double, $this->family] = $this->inHotel($this->hotel, fn (): array => [
            RatePlan::factory()->for($doubleType)->create(['base_price' => '150000.00']),
            RatePlan::factory()->for($familyType)->create(['base_price' => '250000.00']),
        ]);
    }

    private function bookAndCheckIn(string $guest, RatePlan $plan, string $arrival, string $departure, Room $room): Booking
    {
        $booking = $this->book($this->hotel, [$this->roomLine($plan, $arrival, $departure)], ['guest' => ['first_name' => $guest, 'last_name' => 'Guest']]);

        $this->inHotel($this->hotel, fn () => app(StayService::class)->checkIn($booking, [
            'guest' => ['first_name' => $guest, 'last_name' => 'Guest'],
            'document' => ['type' => 'passport', 'number' => 'P'.$room->number.'000', 'verified' => true],
            'rooms' => [BookingRoom::query()->where('booking_id', $booking->id)->value('id') => $room->id],
        ], $this->receptionist));

        return $booking;
    }

    private function later(string $utc): void
    {
        $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));
        $this->withSession([EnforceIdleTimeout::SESSION_KEY => now()->getTimestamp()]);
    }

    public function test_today_shows_arrivals_departures_guests_in_house_and_occupancy(): void
    {
        $leaving = $this->bookAndCheckIn('Leaving', $this->double, '2026-12-01', '2026-12-03', $this->rooms['101']);
        $staying = $this->bookAndCheckIn('Staying', $this->family, '2026-12-01', '2026-12-06', $this->rooms['201']);
        $left = $this->bookAndCheckIn('Left', $this->double, '2026-12-01', '2026-12-03', $this->rooms['102']);
        $this->later('2026-12-03 06:00:00');
        $cash = PaymentMethod::factory()->for($this->hotel)->create(['name' => 'Cash']);
        $this->inHotel($this->hotel, fn () => app(PaymentService::class)->record(Folio::of($left), ['payment_method_id' => $cash->id, 'amount' => '300000'], $this->receptionist));
        $this->inHotel($this->hotel, fn () => app(StayService::class)->checkOut($left, $this->receptionist));
        $arriving = $this->book($this->hotel, [$this->roomLine($this->double, '2026-12-03', '2026-12-05')], ['guest' => ['first_name' => 'Arriving', 'last_name' => 'Guest'], 'arrival_time' => '15:00']);
        $this->inHotel($this->hotel, fn () => app(StayService::class)->assign(BookingRoom::query()->where('booking_id', $arriving->id)->sole(), $this->rooms['103'], $this->receptionist));
        $this->book($this->hotel, [$this->roomLine($this->double, '2026-12-04', '2026-12-05')]);
        Hotel::query()->whereKey($this->hotel->id)->update(['check_out_time' => '10:30:00']);

        $this->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('today.counts', ['arrivals' => 1, 'arrivals_done' => 0, 'departures' => 2, 'departures_done' => 1, 'in_house' => 2, 'in_house_guests' => 4])
            ->where('today.arrivals.0.number', $arriving->number)
            ->where('today.arrivals.0.arrival_time', '15:00')
            ->where('today.arrivals.0.rooms', [['type' => 'DBL', 'number' => '103']])
            ->where('today.departures.0.number', $leaving->number)
            ->where('today.departures.1.status', 'checked_out')
            ->where('today.in_house.0.number', $leaving->number)
            ->where('today.in_house.1.number', $staying->number)
            ->where('today.in_house.1.rooms', [['type' => 'FAM', 'number' => '201']])
            ->where('today.occupancy', ['capacity' => 4, 'blocked' => 0, 'sold' => 2, 'free' => 2])
            ->where('today.room_types.0', ['id' => $this->double->room_type_id, 'name' => 'Double', 'code' => 'DBL', 'capacity' => 3, 'blocked' => 0, 'booked' => 1, 'available' => 2])
            ->where('checkOutTime', '10:30')
            ->where('roomsToClean.0.number', '102')
            ->where('roomsToClean.0.occupied', false)
            ->has('activity', 8));
    }

    public function test_rooms_are_marked_clean_by_staff_who_may(): void
    {
        Room::query()->whereKey($this->rooms['102']->id)->update(['housekeeping_status' => 'dirty']);
        $this->actingAsStaff(Role::Housekeeping, hotel: $this->hotel);

        $this->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('today', null)
            ->where('checkOutTime', null)
            ->where('activity', null)
            ->where('roomsToClean.0.number', '102'));

        $this->patch("/admin/rooms/{$this->rooms['102']->id}/housekeeping", ['status' => 'sparkling'])->assertSessionHasErrors('status');
        $this->patch("/admin/rooms/{$this->rooms['102']->id}/housekeeping", ['status' => 'clean'])->assertSessionHasNoErrors()->assertSessionHas('success', 'Room 102 is now Clean.');

        $this->assertSame('clean', $this->rooms['102']->fresh()->housekeeping_status->value);
        $log = ActivityLog::query()->where('event', 'room_status.changed')->sole();
        $this->assertSame([['status' => 'dirty'], ['status' => 'clean'], ['reason' => 'housekeeping']], [$log->old_values, $log->new_values, $log->properties]);

        $this->actingAsStaff(Role::Accountant, hotel: $this->hotel);
        $this->patch("/admin/rooms/{$this->rooms['102']->id}/housekeeping", ['status' => 'dirty'])->assertForbidden();
        $foreign = $this->inAnotherHotel(fn (Hotel $hotel) => Room::factory()->for(RoomType::factory()->for($hotel))->create());
        $this->actingAsStaff(Role::Housekeeping, hotel: $this->hotel);
        $this->patch("/admin/rooms/{$foreign->id}/housekeeping", ['status' => 'clean'])->assertNotFound();
    }
}
