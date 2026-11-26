<?php

namespace Tests\Feature\Bookings;

use App\Enums\DocumentType;
use App\Enums\Role;
use App\Http\Middleware\EnforceIdleTimeout;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\Guest;
use App\Models\GuestDocument;
use App\Models\Hotel;
use App\Models\PaymentMethod;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomAssignment;
use App\Models\RoomType;
use App\Models\User;
use App\Services\Bookings\StayService;
use App\Services\Guests\GuestDocumentService;
use App\Services\Inventory\AvailabilityService;
use App\Services\Inventory\RoomBlockService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\MakesBookings;
use Tests\TestCase;

/**
 * Stays (FR-4.12, FR-5.2–5.5, FR-5.8): room suggestion and assignment, check-in with the ID
 * document, check-out (early departure), room moves, extensions and the registration card.
 *
 * Today is Thu 3 Dec 2026 in the hotel (Africa/Dar_es_Salaam). Double rooms 101 (clean) and
 * 102 (dirty) at 150,000 (weekdays) / 180,000 (Fri, Sat); family room 201 at 250,000.
 */
class StayTest extends TestCase
{
    use MakesBookings;
    use RefreshDatabase;

    private User $receptionist;

    private Hotel $hotel;

    private RoomType $double;

    private RoomType $family;

    private RatePlan $roomOnly;

    private RatePlan $familyPlan;

    private Room $clean;

    private Room $dirty;

    private Room $familyRoom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'UTC'));
        $this->receptionist = $this->actingAsStaff(Role::Receptionist);
        $this->hotel = $this->receptionist->hotel;
        $this->double = RoomType::factory()->for($this->hotel)->create(['name' => 'Double', 'code' => 'DBL', 'sort_order' => 1]);
        $this->family = RoomType::factory()->for($this->hotel)->create(['name' => 'Family', 'code' => 'FAM', 'sort_order' => 2, 'max_adults' => 4]);
        $this->dirty = Room::factory()->for($this->double)->dirty()->create(['number' => '102']);
        $this->clean = Room::factory()->for($this->double)->create(['number' => '101']);
        $this->familyRoom = Room::factory()->for($this->family)->create(['number' => '201']);
        [$this->roomOnly, $this->familyPlan] = $this->inHotel($this->hotel, fn (): array => [
            RatePlan::factory()->for($this->double)->create(['code' => 'RO', 'base_price' => '150000.00', 'weekend_price' => '180000.00']),
            RatePlan::factory()->for($this->family)->create(['code' => 'FB', 'base_price' => '250000.00']),
        ]);
    }

    private function booking(string $arrival = '2026-12-03', string $departure = '2026-12-05', ?RatePlan $plan = null): Booking
    {
        return $this->book($this->hotel, [$this->roomLine($plan ?? $this->roomOnly, $arrival, $departure)], ['guest' => ['first_name' => 'Amina', 'last_name' => 'Juma', 'email' => 'amina@example.com']]);
    }

    /**
     * Pay on the booking's main bill as the current user, the way the front desk does.
     */
    private function pay(Booking $booking, string $amount): void
    {
        $method = PaymentMethod::factory()->for($this->hotel)->create(['name' => 'Cash '.$amount]);

        $this->post("/admin/bookings/{$booking->id}/payments", ['payment_method_id' => $method->id, 'amount' => $amount])->assertSessionHasNoErrors();
    }

    private function bookingRoom(Booking $booking): BookingRoom
    {
        return BookingRoom::query()->where('booking_id', $booking->id)->sole();
    }

    /**
     * @return array<string, mixed>
     */
    private function checkInPayload(Booking $booking, ?Room $room = null, array $overrides = []): array
    {
        return [
            'guest' => ['first_name' => 'Amina', 'last_name' => 'Juma', 'email' => 'amina@example.com', 'phone' => '+255 712 345 678', 'nationality' => 'tz', 'date_of_birth' => '1990-05-04'],
            'document' => ['type' => 'passport', 'number' => 'TZ 1234567', 'issuing_country' => 'TZ', 'expiry_date' => '2031-01-01', 'verified' => true],
            'rooms' => [$this->bookingRoom($booking)->id => ($room ?? $this->clean)->id],
            ...$overrides,
        ];
    }

    private function checkIn(Booking $booking, ?Room $room = null): void
    {
        $this->post("/admin/bookings/{$booking->id}/check-in", $this->checkInPayload($booking, $room))->assertSessionHasNoErrors();
    }

    /**
     * Move the clock on while the receptionist stays signed in (the idle timeout would log out).
     */
    private function later(string $utc): void
    {
        $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));
        $this->withSession([EnforceIdleTimeout::SESSION_KEY => now()->getTimestamp()]);
    }

    private function available(RoomType $type, string $night): int
    {
        return $this->inHotel($this->hotel, fn (): int => app(AvailabilityService::class)->forRange(CarbonImmutable::parse($night), CarbonImmutable::parse($night), [$type->id])[$type->id][$night]['available']);
    }

    /**
     * @return list<array{0: string, 1: string, 2: string}> room number, from, until of the active segments
     */
    private function segments(BookingRoom $bookingRoom): array
    {
        return RoomAssignment::query()->with('room:id,number')->where('booking_room_id', $bookingRoom->id)->whereNull('released_at')->orderByRaw('lower(stay)')->get()
            ->map(fn (RoomAssignment $assignment): array => [$assignment->room->number, ...$assignment->bounds()])->all();
    }

    public function test_a_clean_room_is_suggested_and_assigned_before_arrival(): void
    {
        $booking = $this->booking('2026-12-10', '2026-12-12');
        $bookingRoom = $this->bookingRoom($booking);

        $this->assertSame('101', $this->inHotel($this->hotel, fn () => app(StayService::class)->suggest($bookingRoom)?->number), 'clean before dirty');
        $this->get("/admin/bookings/{$booking->id}")->assertInertia(fn (Assert $page) => $page
            ->where('can.assign_room', true)
            ->where('rooms.0.choice.suggested_room_id', $this->clean->id)
            ->where('rooms.0.choice.options.0.number', '101')
            ->where('rooms.0.choice.options.2.same_type', false));

        $this->post("/admin/booking-rooms/{$bookingRoom->id}/assign", ['room_id' => $this->dirty->id])->assertSessionHasNoErrors();
        $this->assertSame([['102', '2026-12-10', '2026-12-12']], $this->segments($bookingRoom));

        $this->post("/admin/booking-rooms/{$bookingRoom->id}/assign", ['room_id' => $this->clean->id])->assertSessionHasNoErrors();
        $this->assertSame([['101', '2026-12-10', '2026-12-12']], $this->segments($bookingRoom));
        $this->assertSame('reassigned', RoomAssignment::query()->whereNotNull('released_at')->sole()->release_reason);
        $this->assertEquals(['room' => '101', 'previous' => ['102'], 'position' => 1], ActivityLog::query()->where('event', 'booking.room_assigned')->latest('id')->first()->properties);

        $other = $this->booking('2026-12-11', '2026-12-13');
        $this->post("/admin/booking-rooms/{$this->bookingRoom($other)->id}/assign", ['room_id' => $this->clean->id])->assertSessionHasErrors(['room_id' => 'Room 101 is not free for these nights.']);

        $this->delete("/admin/booking-rooms/{$bookingRoom->id}/assignment")->assertSessionHasNoErrors();
        $this->assertSame([], $this->segments($bookingRoom));
    }

    public function test_an_upgrade_counts_against_the_assigned_room_type(): void
    {
        $booking = $this->booking('2026-12-10', '2026-12-12');

        $this->post("/admin/booking-rooms/{$this->bookingRoom($booking)->id}/assign", ['room_id' => $this->familyRoom->id])->assertSessionHasNoErrors();
        $this->assertSame([2, 0], [$this->available($this->double, '2026-12-10'), $this->available($this->family, '2026-12-10')]);

        $sold = $this->booking('2026-12-20', '2026-12-21', $this->familyPlan);
        $upgrade = $this->booking('2026-12-20', '2026-12-21');
        $this->post("/admin/booking-rooms/{$this->bookingRoom($upgrade)->id}/assign", ['room_id' => $this->familyRoom->id])
            ->assertSessionHasErrors('room_id');
        $this->assertSame([], $this->segments($this->bookingRoom($upgrade)), 'the family room is sold to '.$sold->number);
    }

    public function test_check_in_records_the_passport_and_occupies_the_room(): void
    {
        $booking = $this->booking();

        $this->get("/admin/bookings/{$booking->id}/check-in")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Bookings/CheckIn')
            ->where('rooms.0.suggested_room_id', $this->clean->id)
            ->where('guest.first_name', 'Amina')
            ->where('can.override', false));

        $this->post("/admin/bookings/{$booking->id}/check-in", $this->checkInPayload($booking))
            ->assertRedirect("/admin/bookings/{$booking->id}")
            ->assertSessionHas('success', 'Amina Juma is checked in.');

        $booking->refresh();
        $this->assertSame(['checked_in', $this->receptionist->id], [$booking->status->value, $booking->checked_in_by]);
        $this->assertSame([['101', '2026-12-03', '2026-12-05']], $this->segments($this->bookingRoom($booking)));
        $guest = Guest::query()->sole();
        $this->assertSame(['TZ', '1990-05-04'], [$guest->nationality, $guest->date_of_birth->toDateString()]);
        $document = GuestDocument::query()->sole();
        $this->assertSame(['TZ 1234567', $this->receptionist->id], [$document->number, $document->verified_by]);
        $this->assertEquals(['rooms' => ['101'], 'document' => 'passport •••• 4567', 'override' => false], ActivityLog::query()->where('event', 'booking.checked_in')->sole()->properties);
        $this->assertStringNotContainsString('1234567', (string) json_encode(ActivityLog::query()->get()->toArray()));

        $this->get("/admin/bookings/{$booking->id}")->assertInertia(fn (Assert $page) => $page->where('can.check_out', true)->where('can.check_in', false)->where('rooms.0.assignments.0.room.number', '101'));
    }

    public function test_an_existing_document_can_be_verified_at_check_in(): void
    {
        $booking = $this->booking();
        $document = $this->inHotel($this->hotel, fn () => app(GuestDocumentService::class)->add($booking->guest, DocumentType::NationalId, '19900504-12345-00001-23', 'TZ', null, false, $this->receptionist));

        $this->post("/admin/bookings/{$booking->id}/check-in", $this->checkInPayload($booking, overrides: ['document' => null, 'verify_document_id' => $document->id]))->assertSessionHasNoErrors();

        $this->assertNotNull($document->fresh()->verified_at);
        $this->assertSame(1, GuestDocument::query()->count());
    }

    public function test_check_in_rules(): void
    {
        $early = $this->booking('2026-12-04', '2026-12-05');
        $this->post("/admin/bookings/{$early->id}/check-in", $this->checkInPayload($early))->assertSessionHas('error', __('bookings.errors.check_in_early', ['date' => '2026-12-04']));
        $this->get("/admin/bookings/{$early->id}/check-in")->assertRedirect("/admin/bookings/{$early->id}");

        $booking = $this->booking();
        $this->post("/admin/bookings/{$booking->id}/check-in", $this->checkInPayload($booking, overrides: ['document' => null]))->assertSessionHasErrors(['document' => __('bookings.errors.id_required')]);
        $this->post("/admin/bookings/{$booking->id}/check-in", $this->checkInPayload($booking, overrides: ['document' => ['type' => 'passport', 'number' => 'AB1', 'verified' => false]]))->assertSessionHasErrors('document');
        $this->post("/admin/bookings/{$booking->id}/check-in", $this->checkInPayload($booking, overrides: ['document' => ['type' => 'passport', 'number' => '<script>', 'verified' => true]]))->assertSessionHasErrors('document.number');

        $key = 'rooms.'.$this->bookingRoom($booking)->id;
        $this->post("/admin/bookings/{$booking->id}/check-in", $this->checkInPayload($booking, $this->dirty))->assertSessionHasErrors([$key => 'Room 102 is Dirty. A manager can override this.']);
        $this->post("/admin/bookings/{$booking->id}/check-in", $this->checkInPayload($booking, $this->dirty, ['override' => true]))->assertSessionHasErrors($key);
        $this->assertSame('confirmed', $booking->fresh()->status->value);
        $this->assertSame(0, GuestDocument::query()->count(), 'nothing of a refused check-in is kept');

        $this->actingAsStaff(Role::Manager, hotel: $this->hotel);
        $this->post("/admin/bookings/{$booking->id}/check-in", $this->checkInPayload($booking, $this->dirty, ['override' => true]))->assertSessionHasNoErrors();
        $this->assertTrue(ActivityLog::query()->where('event', 'booking.checked_in')->sole()->properties['override']);
    }

    public function test_check_out_on_the_departure_day_leaves_the_room_dirty(): void
    {
        $booking = $this->booking();
        $this->checkIn($booking);
        $this->later('2026-12-05 08:00:00');

        $this->get("/admin/bookings/{$booking->id}")->assertInertia(fn (Assert $page) => $page->where('stay.early_departure', false));
        $this->pay($booking, '330000');
        $this->post("/admin/bookings/{$booking->id}/check-out")->assertSessionHasNoErrors()->assertSessionHas('success');

        $booking->refresh();
        $this->assertSame(['checked_out', '2026-12-05', '330000.00'], [$booking->status->value, $booking->departure->toDateString(), $booking->total_amount]);
        $this->assertSame('dirty', $this->clean->fresh()->housekeeping_status->value);
        $this->assertSame(['status' => 'clean'], ActivityLog::query()->where('event', 'room_status.changed')->sole()->old_values);
        $this->assertEquals(['rooms' => ['101'], 'early_departure' => false, 'planned_departure' => '2026-12-05', 'balance' => null], ActivityLog::query()->where('event', 'booking.checked_out')->sole()->properties);

        $this->post("/admin/bookings/{$booking->id}/check-out")->assertSessionHas('error');
    }

    public function test_an_early_departure_releases_the_remaining_nights(): void
    {
        $booking = $this->booking('2026-12-03', '2026-12-07');
        $this->checkIn($booking);
        $this->later('2026-12-05 08:00:00');
        $this->assertSame(1, $this->available($this->double, '2026-12-05'));

        // The two nights used are what is owed: paying them settles the bill once the rest is released.
        $this->pay($booking, '330000');
        $this->post("/admin/bookings/{$booking->id}/check-out")->assertSessionHasNoErrors()->assertSessionHas('success');

        $booking->refresh();
        $bookingRoom = $this->bookingRoom($booking);
        $this->assertSame(['2026-12-05', '330000.00', '330000.00'], [$booking->departure->toDateString(), $booking->total_amount, $bookingRoom->amount]);
        $this->assertSame(['2026-12-03', '2026-12-04'], DB::table('booking_room_nights')->where('booking_room_id', $bookingRoom->id)->orderBy('date')->pluck('date')->all());
        $this->assertSame([['101', '2026-12-03', '2026-12-05']], $this->segments($bookingRoom));
        $this->assertSame([2, 2], [$this->available($this->double, '2026-12-05'), $this->available($this->double, '2026-12-06')]);
        $this->assertTrue(ActivityLog::query()->where('event', 'booking.checked_out')->sole()->properties['early_departure']);
    }

    public function test_a_guest_moves_to_another_room_keeping_the_prices(): void
    {
        $booking = $this->booking('2026-12-03', '2026-12-06');
        $this->checkIn($booking);
        $bookingRoom = $this->bookingRoom($booking);
        $this->later('2026-12-04 08:00:00');

        $this->post("/admin/booking-rooms/{$bookingRoom->id}/move", ['room_id' => $this->familyRoom->id])->assertSessionHasErrors('reason');
        $this->post("/admin/booking-rooms/{$bookingRoom->id}/move", ['room_id' => $this->familyRoom->id, 'reason' => 'Air conditioning broken'])->assertSessionHasNoErrors();

        $this->assertSame([['101', '2026-12-03', '2026-12-04'], ['201', '2026-12-04', '2026-12-06']], $this->segments($bookingRoom));
        $this->assertSame('dirty', $this->clean->fresh()->housekeeping_status->value);
        $this->assertSame('510000.00', $bookingRoom->fresh()->amount, 'a free upgrade keeps the prices');
        $this->assertSame([2, 0], [$this->available($this->double, '2026-12-04'), $this->available($this->family, '2026-12-04')]);
        $this->assertEquals(['from' => '101', 'to' => '201', 'reason' => 'Air conditioning broken', 'repriced' => false, 'amount' => ['510000.00', '510000.00']], ActivityLog::query()->where('event', 'booking.room_moved')->sole()->properties);
    }

    public function test_a_move_can_price_the_remaining_nights_again(): void
    {
        $booking = $this->booking('2026-12-03', '2026-12-06');
        $this->checkIn($booking);
        $bookingRoom = $this->bookingRoom($booking);
        $this->later('2026-12-04 08:00:00');

        $this->post("/admin/booking-rooms/{$bookingRoom->id}/move", ['room_id' => $this->familyRoom->id, 'reason' => 'Guest asked for more space', 'rate_plan_id' => $this->roomOnly->id])->assertSessionHasErrors('rate_plan_id');
        $this->post("/admin/booking-rooms/{$bookingRoom->id}/move", ['room_id' => $this->familyRoom->id, 'reason' => 'Guest asked for more space', 'rate_plan_id' => $this->familyPlan->id])->assertSessionHasNoErrors();

        $bookingRoom->refresh();
        $this->assertSame([$this->family->id, $this->familyPlan->id, '650000.00'], [$bookingRoom->room_type_id, $bookingRoom->rate_plan_id, $bookingRoom->amount]);
        $this->assertSame(['2026-12-03' => '150000.00', '2026-12-04' => '250000.00', '2026-12-05' => '250000.00'], DB::table('booking_room_nights')->where('booking_room_id', $bookingRoom->id)->orderBy('date')->pluck('price', 'date')->all());
        $this->assertSame('650000.00', $booking->fresh()->total_amount);
    }

    public function test_moving_into_a_dirty_room_needs_a_manager(): void
    {
        $booking = $this->booking();
        $this->checkIn($booking);
        $bookingRoom = $this->bookingRoom($booking);

        $this->post("/admin/booking-rooms/{$bookingRoom->id}/move", ['room_id' => $this->dirty->id, 'reason' => 'Noise', 'override' => true])->assertSessionHasErrors('room_id');

        $this->actingAsStaff(Role::Manager, hotel: $this->hotel);
        $this->post("/admin/booking-rooms/{$bookingRoom->id}/move", ['room_id' => $this->dirty->id, 'reason' => 'Noise', 'override' => true])->assertSessionHasNoErrors();
        $this->assertSame([['102', '2026-12-03', '2026-12-05']], $this->segments($bookingRoom), 'moved on the arrival day: the whole stay');
    }

    public function test_a_stay_is_extended_in_the_same_room(): void
    {
        $booking = $this->booking();
        $this->checkIn($booking);
        $bookingRoom = $this->bookingRoom($booking);

        $this->post("/admin/booking-rooms/{$bookingRoom->id}/extend", ['departure' => '2026-12-05'])->assertSessionHasErrors('departure');
        $this->post("/admin/booking-rooms/{$bookingRoom->id}/extend", ['departure' => '2026-12-07'])->assertSessionHasNoErrors();

        $booking->refresh();
        $bookingRoom->refresh();
        $this->assertSame(['2026-12-07', '660000.00', '660000.00'], [$booking->departure->toDateString(), $bookingRoom->amount, $booking->total_amount]);
        $this->assertSame([['101', '2026-12-03', '2026-12-07']], $this->segments($bookingRoom));
        $this->assertSame(1, $this->available($this->double, '2026-12-06'));

        $next = $this->booking('2026-12-08', '2026-12-09');
        $this->post("/admin/booking-rooms/{$this->bookingRoom($next)->id}/assign", ['room_id' => $this->clean->id])->assertSessionHasNoErrors();
        $this->post("/admin/booking-rooms/{$bookingRoom->id}/extend", ['departure' => '2026-12-09'])->assertSessionHasErrors(['departure' => 'Room 101 is not free for these nights.']);
        $this->assertSame('2026-12-07', $booking->fresh()->departure->toDateString());
    }

    public function test_a_blocked_room_is_never_offered_or_assigned(): void
    {
        $booking = $this->booking('2026-12-10', '2026-12-12');
        $this->inHotel($this->hotel, fn () => app(RoomBlockService::class)->block([$this->clean->id], CarbonImmutable::parse('2026-12-11'), CarbonImmutable::parse('2026-12-11'), 'Leak', null, $this->receptionist));

        $this->get("/admin/bookings/{$booking->id}")->assertInertia(fn (Assert $page) => $page->where('rooms.0.choice.options', fn ($options): bool => collect($options)->doesntContain('number', '101')));
        $this->post("/admin/booking-rooms/{$this->bookingRoom($booking)->id}/assign", ['room_id' => $this->clean->id])->assertSessionHasErrors('room_id');
    }

    public function test_the_registration_card_shows_the_masked_id(): void
    {
        $booking = $this->booking();
        $this->checkIn($booking);

        $response = $this->get("/admin/bookings/{$booking->id}/registration-card")->assertOk();

        $response->assertSee('Amina Juma')->assertSee($booking->number)->assertSee('•••• 4567')->assertSee('101');
        $this->assertStringNotContainsString('1234567', $response->getContent());
    }

    public function test_stay_actions_need_their_permissions_and_the_hotel(): void
    {
        $booking = $this->booking();
        $bookingRoom = $this->bookingRoom($booking);
        $foreign = $this->inAnotherHotel(function (Hotel $hotel): BookingRoom {
            $booking = Booking::factory()->for(Guest::factory()->for($hotel))->create();
            $room = new BookingRoom;
            $room->forceFill(['booking_id' => $booking->id, 'arrival' => '2026-12-10', 'departure' => '2026-12-11', 'currency' => 'TZS'])->save();

            return $room;
        });

        $this->post("/admin/booking-rooms/{$foreign->id}/assign", ['room_id' => $this->clean->id])->assertNotFound();

        $this->actingAsStaff(Role::Accountant, hotel: $this->hotel);
        $this->get("/admin/bookings/{$booking->id}/check-in")->assertForbidden();
        $this->post("/admin/bookings/{$booking->id}/check-in", $this->checkInPayload($booking))->assertForbidden();
        $this->post("/admin/bookings/{$booking->id}/check-out")->assertForbidden();
        $this->get("/admin/bookings/{$booking->id}/registration-card")->assertForbidden();
        $this->post("/admin/booking-rooms/{$bookingRoom->id}/assign", ['room_id' => $this->clean->id])->assertForbidden();
        $this->post("/admin/booking-rooms/{$bookingRoom->id}/move", ['room_id' => $this->clean->id, 'reason' => 'x'])->assertForbidden();
        $this->post("/admin/booking-rooms/{$bookingRoom->id}/extend", ['departure' => '2026-12-09'])->assertForbidden();

        $this->assertSame('confirmed', $booking->fresh()->status->value);
    }
}
