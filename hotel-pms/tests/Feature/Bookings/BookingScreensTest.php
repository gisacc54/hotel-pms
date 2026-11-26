<?php

namespace Tests\Feature\Bookings;

use App\Enums\Role;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Tax;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\MakesBookings;
use Tests\TestCase;

/**
 * FR-4.5 bookings list (search, periods, filters) and FR-4.6 booking details with nightly prices,
 * totals and history; readable with bookings.view, per hotel only.
 */
class BookingScreensTest extends TestCase
{
    use MakesBookings;
    use RefreshDatabase;

    private User $receptionist;

    private Hotel $hotel;

    private RatePlan $roomOnly;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00:00', 'UTC'));
        $this->receptionist = $this->actingAsStaff(Role::Receptionist);
        $this->hotel = $this->receptionist->hotel;
        $type = RoomType::factory()->for($this->hotel)->create(['name' => 'Double', 'code' => 'DBL']);
        Room::factory()->for($type)->count(3)->create();
        $this->roomOnly = $this->inHotel($this->hotel, fn () => RatePlan::factory()->for($type)->create(['name' => 'Room only', 'code' => 'RO', 'base_price' => '150000.00', 'weekend_price' => '180000.00']));
    }

    /**
     * @return list<string> booking numbers on the list for this query
     */
    private function listed(string $query = ''): array
    {
        $numbers = [];

        $this->get('/admin/bookings'.($query !== '' ? '?'.$query : ''))->assertOk()->assertInertia(function (Assert $page) use (&$numbers): void {
            $page->component('Bookings/Index');
            $numbers = array_column($page->toArray()['props']['bookings']['data'], 'number');
        });

        return $numbers;
    }

    public function test_the_list_finds_bookings_by_guest_phone_email_number_and_filters(): void
    {
        $amina = $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-05')], ['guest' => ['first_name' => 'Amina', 'last_name' => 'Juma', 'email' => 'amina@example.com', 'phone' => '+255 712 345 678']]);
        $baraka = $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-10-10', '2026-10-12')], ['guest' => ['first_name' => 'Baraka', 'last_name' => 'Moshi']]);
        $guest = Guest::factory()->for($this->hotel)->create(['first_name' => 'Zawadi', 'last_name' => 'Said']);
        $past = Booking::factory()->for($guest)->create(['number' => 'B-2026-09001', 'status' => 'checked_out', 'arrival' => '2026-09-20', 'departure' => '2026-09-22']);
        $inHouse = Booking::factory()->for($guest)->create(['number' => 'B-2026-09002', 'status' => 'checked_in', 'arrival' => '2026-09-30', 'departure' => '2026-10-03']);
        $cancelled = Booking::factory()->for($guest)->create(['number' => 'B-2026-09003', 'status' => 'cancelled', 'arrival' => '2026-11-01', 'departure' => '2026-11-02']);
        $ota = Booking::factory()->ota()->for($guest)->create(['number' => 'B-2026-09004', 'ota_reservation_code' => '4455667788', 'arrival' => '2026-11-05', 'departure' => '2026-11-07']);
        $this->inAnotherHotel(fn (Hotel $hotel) => Booking::factory()->for(Guest::factory()->for($hotel)->create(['first_name' => 'Amina']))->create(['number' => 'B-2026-99999']));

        $this->assertSame([$inHouse->number, $baraka->number, $ota->number, $amina->number], $this->listed(), 'upcoming and in-house, by arrival');
        $this->assertSame([$inHouse->number], $this->listed('period=in_house'));
        $this->assertSame([$past->number], $this->listed('period=past'));
        $this->assertSame([$amina->number], $this->listed('search=amina'));
        $this->assertSame([$amina->number], $this->listed('search=0712+345+678'), 'local phone format');
        $this->assertSame([$amina->number], $this->listed('search=AMINA@example'));
        $this->assertSame([$baraka->number], $this->listed('search='.$baraka->number));
        $this->assertSame([$ota->number], $this->listed('search=4455667788'));
        $this->assertSame([$ota->number], $this->listed('source=ota'));
        $this->assertSame([$cancelled->number], $this->listed('period=all&status=cancelled'));
        $this->assertCount(6, $this->listed('period=all'));
    }

    public function test_the_details_page_shows_rooms_nightly_prices_totals_and_history(): void
    {
        Tax::factory()->for($this->hotel)->fixed('2000.00', 'per_person_night')->create(['name' => 'City levy']);
        $booking = $this->book($this->hotel, [
            $this->roomLine($this->roomOnly, '2026-12-03', '2026-12-05'),
            $this->roomLine($this->roomOnly, '2026-12-03', '2026-12-04', 1),
        ], ['guest' => ['first_name' => 'Amina', 'last_name' => 'Juma'], 'notes' => 'Quiet room'], $this->receptionist);

        $this->get("/admin/bookings/{$booking->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Bookings/Show')
            ->where('booking.number', 'B-2026-00001')
            ->where('booking.status', 'confirmed')
            ->where('booking.nights', 2)
            ->where('booking.notes', 'Quiet room')
            ->where('booking.created_by', $this->receptionist->name)
            ->where('guest.name', 'Amina Juma')
            ->has('rooms', 2)
            ->where('rooms.0.nights', [['date' => '2026-12-03', 'price' => '150000.00'], ['date' => '2026-12-04', 'price' => '180000.00']])
            ->where('rooms.0.room_type.code', 'DBL')
            ->where('rooms.0.rate_plan.code', 'RO')
            ->where('rooms.0.assignments', [])
            ->where('rooms.1.amount', '150000.00')
            ->where('totals', ['amount' => '480000.00', 'included_taxes' => '0.00', 'added_taxes' => '10000.00', 'total' => '490000.00'])
            ->where('bill', ['count' => 1, 'total' => '490000.00', 'prepaid' => '0.00', 'paid' => '0.00', 'balance' => '490000.00'])
            ->where('history.0.label', 'Booking created')
            ->where('history.0.user', $this->receptionist->name)
            ->where('fees.cancel', ['amount' => '0.00', 'free_until' => null, 'note' => null, 'policies' => []])
            ->where('can', [
                'manage' => true, 'cancel' => true, 'cancel_without_reason' => false, 'check_in_out' => true, 'override_room_status' => false,
                'change_stay' => true, 'edit_details' => true, 'cancel_booking' => true, 'mark_no_show' => false,
                'check_in' => false, 'check_out' => false, 'check_out_with_balance' => false, 'record_payments' => true, 'assign_room' => true,
                'move_room' => false, 'extend' => false, 'registration_card' => true,
            ]));
    }

    public function test_accountants_read_bookings_housekeeping_cannot(): void
    {
        $booking = $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-04')]);

        $this->actingAsStaff(Role::Accountant, hotel: $this->hotel);
        $this->get('/admin/bookings')->assertOk();
        $this->get("/admin/bookings/{$booking->id}")->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.manage', false)->where('can.check_in_out', false));

        $this->actingAsStaff(Role::Housekeeping, hotel: $this->hotel);
        $this->get('/admin/bookings')->assertForbidden();
        $this->get("/admin/bookings/{$booking->id}")->assertForbidden();
    }

    public function test_a_booking_of_another_hotel_is_not_found(): void
    {
        $foreign = $this->inAnotherHotel(fn (Hotel $hotel) => Booking::factory()->for(Guest::factory()->for($hotel))->create());

        $this->get("/admin/bookings/{$foreign->id}")->assertNotFound();
        $this->post("/admin/bookings/{$foreign->id}/confirmation")->assertNotFound();
    }
}
