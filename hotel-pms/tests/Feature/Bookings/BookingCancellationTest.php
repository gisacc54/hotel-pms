<?php

namespace Tests\Feature\Bookings;

use App\Enums\Role;
use App\Events\AvailabilityChanged;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\CancellationPolicy;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomAssignment;
use App\Models\RoomType;
use App\Models\User;
use App\Services\Inventory\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MakesBookings;
use Tests\TestCase;

/**
 * FR-4.8 cancellations with the policy fee (free period, first night, percentage, fixed amount,
 * waived) and FR-4.14 no-shows from the arrival date; rule 6: the booking is never deleted.
 *
 * The booking: Thu 3 Dec → Sat 5 Dec 2026, 150,000 + 180,000 = 330,000 TZS.
 */
class BookingCancellationTest extends TestCase
{
    use MakesBookings;
    use RefreshDatabase;

    private User $receptionist;

    private Hotel $hotel;

    private RoomType $double;

    private RatePlan $plan;

    private CancellationPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00:00', 'UTC'));
        $this->receptionist = $this->actingAsStaff(Role::Receptionist);
        $this->hotel = $this->receptionist->hotel;
        $this->double = RoomType::factory()->for($this->hotel)->create(['name' => 'Double']);
        Room::factory()->for($this->double)->create();
        $this->policy = $this->inHotel($this->hotel, fn () => CancellationPolicy::factory()->for($this->hotel)->create(['name' => 'Flexible', 'free_until_days_before' => 7, 'fee_type' => 'first_night']));
        $this->plan = $this->inHotel($this->hotel, fn () => RatePlan::factory()->for($this->double)->create(['base_price' => '150000.00', 'weekend_price' => '180000.00', 'cancellation_policy_id' => $this->policy->id]));
    }

    private function booking(): Booking
    {
        return $this->book($this->hotel, [$this->roomLine($this->plan, '2026-12-03', '2026-12-05')]);
    }

    private function available(string $night): int
    {
        return $this->inHotel($this->hotel, fn (): int => app(AvailabilityService::class)->forRange(CarbonImmutable::parse($night), CarbonImmutable::parse($night), [$this->double->id])[$this->double->id][$night]['available']);
    }

    public function test_cancelling_in_the_free_period_costs_nothing_and_frees_the_room(): void
    {
        $booking = $this->booking();
        $assignment = $this->inHotel($this->hotel, function (): RoomAssignment {
            $assignment = new RoomAssignment;
            $assignment->forceFill(['room_id' => Room::query()->value('id'), 'kind' => 'booking', 'booking_room_id' => BookingRoom::query()->value('id'), 'stay' => '[2026-12-03,2026-12-05)'])->save();

            return $assignment;
        });
        Event::fake([AvailabilityChanged::class]);

        $this->get("/admin/bookings/{$booking->id}")->assertInertia(fn (Assert $page) => $page->where('fees.cancel', ['amount' => '0.00', 'free_until' => '2026-11-26', 'note' => null, 'policies' => ['Flexible']]));
        $this->from("/admin/bookings/{$booking->id}")->post("/admin/bookings/{$booking->id}/cancel", ['reason' => 'Guest changed plans'])
            ->assertRedirect("/admin/bookings/{$booking->id}")
            ->assertSessionHas('success');

        $booking->refresh();
        $this->assertSame(['cancelled', 'Guest changed plans', '0.00', $this->receptionist->id], [$booking->status->value, $booking->cancellation_reason, $booking->cancellation_fee, $booking->cancelled_by]);
        $this->assertNotNull($booking->cancelled_at);
        $this->assertSame(1, $this->available('2026-12-03'));
        $this->assertSame('booking_cancelled', $assignment->fresh()->release_reason);
        $this->assertSame(2, DB::table('booking_room_nights')->count(), 'the prices sold stay on record');
        Event::assertDispatched(AvailabilityChanged::class, fn (AvailabilityChanged $event): bool => [$event->from, $event->to, $event->reason] === ['2026-12-03', '2026-12-04', 'booking_cancelled']);
        $this->assertEquals(['reason' => 'Guest changed plans', 'fee' => '0.00', 'policy_fee' => '0.00', 'fee_waived' => false], ActivityLog::query()->where('event', 'booking.cancelled')->sole()->properties);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function fees(): iterable
    {
        yield 'first night, after the free period' => [['free_until_days_before' => 7, 'fee_type' => 'first_night'], '2026-11-27 09:00:00', '150000.00'];
        yield 'last free day' => [['free_until_days_before' => 7, 'fee_type' => 'first_night'], '2026-11-26 20:59:00', '0.00'];
        yield 'last free day, hotel time' => [['free_until_days_before' => 7, 'fee_type' => 'first_night'], '2026-11-26 21:00:00', '150000.00'];
        yield 'percent of the stay' => [['free_until_days_before' => 2, 'fee_type' => 'percent', 'fee_percent' => '33.3333'], '2026-12-02 09:00:00', '109999.89'];
        yield 'fixed amount' => [['free_until_days_before' => 2, 'fee_type' => 'fixed', 'fee_amount' => '50000.00'], '2026-12-02 09:00:00', '50000.00'];
        yield 'fixed amount, never more than the stay' => [['free_until_days_before' => 2, 'fee_type' => 'fixed', 'fee_amount' => '999999.00'], '2026-12-02 09:00:00', '330000.00'];
        yield 'non-refundable, even early' => [['free_until_days_before' => null, 'fee_type' => 'first_night'], '2026-10-01 09:00:00', '150000.00'];
    }

    /**
     * @param  array<string, mixed>  $terms
     */
    #[DataProvider('fees')]
    public function test_the_fee_follows_the_policy(array $terms, string $cancelledAt, string $fee): void
    {
        $this->policy->update(['fee_percent' => null, 'fee_amount' => null, ...$terms]);
        $booking = $this->booking();
        $this->travelTo(CarbonImmutable::parse($cancelledAt, 'UTC'));

        $this->post("/admin/bookings/{$booking->id}/cancel", ['reason' => 'Test'])->assertSessionHasNoErrors();

        $this->assertSame($fee, $booking->fresh()->cancellation_fee);
    }

    public function test_the_policy_agreed_when_booking_applies_even_after_it_changes(): void
    {
        $booking = $this->booking();
        $this->policy->update(['free_until_days_before' => null]);

        $this->post("/admin/bookings/{$booking->id}/cancel", ['reason' => 'Test'])->assertSessionHasNoErrors();

        $this->assertSame('0.00', $booking->fresh()->cancellation_fee);
    }

    public function test_receptionists_give_a_reason_and_the_fee_can_be_waived(): void
    {
        $booking = $this->booking();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00', 'UTC'));

        $this->post("/admin/bookings/{$booking->id}/cancel", ['reason' => '  '])->assertSessionHasErrors('reason');
        $this->assertSame('confirmed', $booking->fresh()->status->value);

        $this->post("/admin/bookings/{$booking->id}/cancel", ['reason' => 'Flight cancelled', 'waive_fee' => true])->assertSessionHasNoErrors();

        $this->assertSame('0.00', $booking->fresh()->cancellation_fee);
        $this->assertEquals(['reason' => 'Flight cancelled', 'fee' => '0.00', 'policy_fee' => '150000.00', 'fee_waived' => true], ActivityLog::query()->where('event', 'booking.cancelled')->sole()->properties);

        $other = $this->booking();
        $this->actingAsStaff(Role::Manager, hotel: $this->hotel);
        $this->post("/admin/bookings/{$other->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', null, '150000.00'], [$other->fresh()->status->value, $other->fresh()->cancellation_reason, $other->fresh()->cancellation_fee]);
    }

    public function test_only_confirmed_direct_bookings_are_cancelled_here(): void
    {
        Room::factory()->for($this->double)->create();
        $ota = Booking::factory()->ota()->for(Guest::factory()->for($this->hotel))->create();
        $inHouse = $this->booking();
        DB::table('bookings')->where('id', $inHouse->id)->update(['status' => 'checked_in']);
        $cancelled = $this->booking();
        $this->post("/admin/bookings/{$cancelled->id}/cancel", ['reason' => 'First'])->assertSessionHasNoErrors();

        $this->post("/admin/bookings/{$ota->id}/cancel", ['reason' => 'x'])->assertSessionHas('error', __('bookings.errors.ota_cancel'));
        $this->post("/admin/bookings/{$inHouse->id}/cancel", ['reason' => 'x'])->assertSessionHas('error', 'Not possible for a booking that is Checked in.');
        $this->post("/admin/bookings/{$cancelled->id}/cancel", ['reason' => 'Again'])->assertSessionHas('error', 'Not possible for a booking that is Cancelled.');

        $this->assertSame('First', $cancelled->fresh()->cancellation_reason);
        $this->assertSame(['confirmed', 'checked_in'], [$ota->fresh()->status->value, $inHouse->fresh()->status->value]);
        $this->assertSame(1, ActivityLog::query()->where('event', 'booking.cancelled')->count());
    }

    public function test_a_no_show_is_marked_from_the_arrival_date_with_the_policy_fee(): void
    {
        $booking = $this->booking();
        $this->travelTo(CarbonImmutable::parse('2026-12-02 20:59:00', 'UTC'));

        $this->post("/admin/bookings/{$booking->id}/no-show")->assertSessionHas('error', __('bookings.errors.no_show_early', ['date' => '2026-12-03']));

        $this->travelTo(CarbonImmutable::parse('2026-12-02 21:00:00', 'UTC'));
        $this->get("/admin/bookings/{$booking->id}")->assertInertia(fn (Assert $page) => $page->where('can.mark_no_show', true)->where('fees.no_show.amount', '150000.00'));
        $this->post("/admin/bookings/{$booking->id}/no-show")->assertSessionHasNoErrors()->assertSessionHas('success');

        $booking->refresh();
        $this->assertSame(['no_show', '150000.00', $this->receptionist->id], [$booking->status->value, $booking->cancellation_fee, $booking->no_show_by]);
        $this->assertSame(1, $this->available('2026-12-03'));
        $this->assertEquals(['fee' => '150000.00', 'policy_fee' => '150000.00', 'fee_waived' => false], ActivityLog::query()->where('event', 'booking.no_show')->sole()->properties);
    }

    public function test_no_fee_is_computed_for_an_ota_no_show(): void
    {
        $ota = Booking::factory()->ota()->for(Guest::factory()->for($this->hotel))->create(['arrival' => '2026-10-01', 'departure' => '2026-10-03']);

        $this->post("/admin/bookings/{$ota->id}/no-show")->assertSessionHasNoErrors();

        $this->assertSame(['no_show', '0.00'], [$ota->fresh()->status->value, $ota->fresh()->cancellation_fee]);
    }

    public function test_cancelling_needs_the_permission_and_the_hotel(): void
    {
        $booking = $this->booking();
        $foreign = $this->inAnotherHotel(fn (Hotel $hotel) => Booking::factory()->for(Guest::factory()->for($hotel))->create());

        $this->post("/admin/bookings/{$foreign->id}/cancel", ['reason' => 'x'])->assertNotFound();

        foreach ([Role::Accountant, Role::Housekeeping] as $role) {
            $this->actingAsStaff($role, hotel: $this->hotel);
            $this->post("/admin/bookings/{$booking->id}/cancel", ['reason' => 'x'])->assertForbidden();
            $this->post("/admin/bookings/{$booking->id}/no-show")->assertForbidden();
        }

        $this->assertSame('confirmed', $booking->fresh()->status->value);
    }

    public function test_cancelled_bookings_can_never_be_deleted(): void
    {
        $booking = $this->booking();
        $this->post("/admin/bookings/{$booking->id}/cancel", ['reason' => 'x']);

        $this->expectExceptionMessage('never deleted');
        DB::table('bookings')->where('id', $booking->id)->delete();
    }
}
