<?php

namespace Tests\Feature\Bookings;

use App\Enums\Role;
use App\Events\AvailabilityChanged;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\DailyRate;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Notifications\BookingConfirmation;
use App\Services\Inventory\AvailabilityService;
use App\Support\Numbers\DocumentNumbers;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;
use Tests\Support\MakesBookings;
use Tests\TestCase;

/**
 * FR-4.1, 4.3, 4.11, 4.13, 4.15: direct bookings priced on the server, numbered without gaps,
 * refused when a room type is full, several rooms per booking, and the confirmation email.
 *
 * Dates: Thu 3 Dec 2026 is a weekday night; Fri 4 and Sat 5 Dec are weekend nights.
 */
class BookingCreationTest extends TestCase
{
    use MakesBookings;
    use RefreshDatabase;

    private User $receptionist;

    private Hotel $hotel;

    private RoomType $double;

    private RatePlan $roomOnly;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00:00', 'UTC'));
        $this->receptionist = $this->actingAsStaff(Role::Receptionist);
        $this->hotel = $this->receptionist->hotel;
        $this->double = RoomType::factory()->for($this->hotel)->create(['name' => 'Double', 'code' => 'DBL', 'max_adults' => 2, 'max_children' => 1]);
        Room::factory()->for($this->double)->count(2)->create();
        $this->roomOnly = $this->plan($this->double, ['name' => 'Room only', 'code' => 'RO', 'base_price' => '150000.00', 'weekend_price' => '180000.00']);
    }

    private function plan(RoomType $type, array $attributes = []): RatePlan
    {
        return $this->inHotel($this->hotel, fn () => RatePlan::factory()->for($type)->create($attributes));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'source' => 'walk_in',
            'guest' => ['first_name' => 'Amina', 'last_name' => 'Juma', 'email' => 'amina@example.com', 'phone' => '+255 712 345 678', 'nationality' => 'tz'],
            'rooms' => [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-05')],
            'arrival_time' => '15:30',
            'notes' => 'Late check-in',
            ...$overrides,
        ];
    }

    private function available(RoomType $type, string $night): int
    {
        return $this->inHotel($this->hotel, fn (): int => app(AvailabilityService::class)->forRange(CarbonImmutable::parse($night), CarbonImmutable::parse($night), [$type->id])[$type->id][$night]['available']);
    }

    public function test_a_receptionist_books_a_walk_in_for_a_new_guest(): void
    {
        Event::fake([AvailabilityChanged::class]);

        $response = $this->post('/admin/bookings', $this->payload(['total_amount' => '1.00']));

        $booking = Booking::query()->sole();
        $response->assertRedirect("/admin/bookings/{$booking->id}")->assertSessionHasNoErrors();
        $this->assertSame('B-2026-00001', $booking->number);
        $this->assertSame(['confirmed', 'walk_in', 'hotel', 'unpaid'], [$booking->status->value, $booking->source->value, $booking->payment_collect->value, $booking->payment_status->value]);
        $this->assertSame(['2026-12-03', '2026-12-05', 2, 'TZS', '15:30', 'Late check-in'], [$booking->arrival->toDateString(), $booking->departure->toDateString(), $booking->adults, $booking->currency, substr((string) $booking->arrival_time, 0, 5), $booking->notes]);
        $this->assertSame('330000.00', $booking->total_amount, 'priced on the server: 150,000 + 180,000; a posted total is ignored');
        $this->assertSame($this->receptionist->id, $booking->created_by);

        $guest = Guest::query()->sole();
        $this->assertSame([$guest->id, 'Amina Juma', 'TZ'], [$booking->guest_id, $guest->fullName(), $guest->nationality]);
        $this->assertTrue(DB::table('booking_guests')->where('booking_id', $booking->id)->where('guest_id', $guest->id)->where('is_primary', true)->exists());

        $room = BookingRoom::query()->sole();
        $this->assertSame([1, $this->double->id, $this->roomOnly->id, '330000.00', 'active'], [$room->position, $room->room_type_id, $room->rate_plan_id, $room->amount, $room->status->value]);
        $this->assertSame(
            [['date' => '2026-12-03', 'price' => '150000.00'], ['date' => '2026-12-04', 'price' => '180000.00']],
            DB::table('booking_room_nights')->where('booking_room_id', $room->id)->orderBy('date')->get(['date', 'price'])->map(fn ($night): array => (array) $night)->all(),
        );

        $this->assertSame([1, 1, 2], [$this->available($this->double, '2026-12-03'), $this->available($this->double, '2026-12-04'), $this->available($this->double, '2026-12-05')], 'booked until the departure day');
        Event::assertDispatched(AvailabilityChanged::class, fn (AvailabilityChanged $event): bool => [$event->hotelId, $event->roomTypeIds, $event->from, $event->to, $event->reason] === [$this->hotel->id, [$this->double->id], '2026-12-03', '2026-12-04', 'booking_created']);

        $log = ActivityLog::query()->where('event', 'booking.created')->sole();
        $this->assertSame([$booking->id, $this->receptionist->id], [$log->subject_id, $log->user_id]);
        $this->assertEquals(['number' => 'B-2026-00001', 'source' => 'walk_in', 'arrival' => '2026-12-03', 'departure' => '2026-12-05', 'rooms' => ['DBL/RO 2026-12-03–2026-12-05 2+0 330000.00'], 'total_amount' => '330000.00'], $log->new_values);
    }

    public function test_booking_numbers_are_gapless_per_year(): void
    {
        $first = $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-04')]);

        $this->inHotel($this->hotel, function (): void {
            try {
                DB::transaction(function (): void {
                    $this->assertSame('B-2026-00002', app(DocumentNumbers::class)->next('booking', '2026', 'B-{period}-{n}'));

                    throw new \RuntimeException('rolled back');
                });
            } catch (\RuntimeException) {
            }
        });

        $second = $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-04')]);
        $this->assertSame(['B-2026-00001', 'B-2026-00002'], [$first->number, $second->number], 'a rolled-back number is given back');

        $this->travelTo(CarbonImmutable::parse('2027-01-01 09:00:00', 'UTC'));
        $this->assertSame('B-2027-00001', $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2027-02-03', '2027-02-04')])->number);

        $other = $this->inAnotherHotel(function (Hotel $hotel): Booking {
            $type = RoomType::factory()->for($hotel)->create();
            Room::factory()->for($type)->create();

            return $this->book($hotel, [$this->roomLine(RatePlan::factory()->for($type)->create(), '2027-02-03', '2027-02-04')]);
        });
        $this->assertSame('B-2027-00001', $other->number, 'each hotel has its own series');
    }

    public function test_a_booking_that_would_oversell_a_night_is_refused(): void
    {
        $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-05')]);
        $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-04', '2026-12-06')]);

        $this->from('/admin/bookings/create')
            ->post('/admin/bookings', $this->payload(['rooms' => [$this->roomLine($this->roomOnly, '2026-12-02', '2026-12-05')]]))
            ->assertRedirect('/admin/bookings/create')
            ->assertSessionHasErrors(['rooms' => 'No Double left on: 2026-12-04.']);

        $this->assertSame(2, Booking::query()->count());
        $this->assertSame(0, Guest::query()->where('first_name', 'Amina')->count(), 'nothing of the refused booking is kept');
        $this->assertSame('B-2026-00003', $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-05', '2026-12-06')])->number);
    }

    public function test_the_last_room_is_refused_inside_the_transaction_too(): void
    {
        $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-04')]);
        $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-04')]);
        $real = app(AvailabilityService::class);
        $calls = 0;

        // The price check read availability before another desk saved the last room; the save,
        // with the room types locked, must still see that nothing is left and refuse.
        $this->mock(AvailabilityService::class, function (MockInterface $mock) use ($real, &$calls): void {
            $mock->shouldReceive('forRange')->andReturnUsing(function (...$arguments) use ($real, &$calls): array {
                $grid = $real->forRange(...$arguments);

                if (++$calls === 1) {
                    $grid[$this->double->id]['2026-12-03']['available'] = 1;
                }

                return $grid;
            });
        });

        $this->post('/admin/bookings', $this->payload(['rooms' => [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-04')]]))
            ->assertSessionHasErrors('rooms');
        $this->assertGreaterThanOrEqual(3, $calls, 'checked again inside the transaction');

        $this->assertSame(2, Booking::query()->count());
        $this->assertSame(0, $this->available($this->double, '2026-12-03'));
        $this->assertSame(3, (int) DB::table('document_sequences')->value('next_value'), 'the refused booking gave its number back');
    }

    public function test_a_group_booking_holds_several_rooms_with_their_own_plans_and_guests(): void
    {
        $family = RoomType::factory()->for($this->hotel)->create(['name' => 'Family', 'code' => 'FAM', 'max_adults' => 4, 'max_children' => 2]);
        Room::factory()->for($family)->create();
        $breakfast = $this->plan($family, ['code' => 'BB', 'meal_plan' => 'breakfast', 'base_price' => '250000.00']);

        $this->post('/admin/bookings', $this->payload(['rooms' => [
            $this->roomLine($this->roomOnly, '2026-12-03', '2026-12-04', 2),
            $this->roomLine($this->roomOnly, '2026-12-03', '2026-12-05', 1),
            $this->roomLine($breakfast, '2026-12-03', '2026-12-04', 3, 2),
        ]]))->assertSessionHasNoErrors();

        $booking = Booking::query()->sole();
        $this->assertSame(['2026-12-03', '2026-12-05', 6, 2, '730000.00'], [$booking->arrival->toDateString(), $booking->departure->toDateString(), $booking->adults, $booking->children, $booking->total_amount]);
        $this->assertSame([[1, '150000.00'], [2, '330000.00'], [3, '250000.00']], BookingRoom::query()->orderBy('position')->get()->map(fn (BookingRoom $room): array => [$room->position, $room->amount])->all());
        $this->assertSame([0, 1, 0], [$this->available($this->double, '2026-12-03'), $this->available($this->double, '2026-12-04'), $this->available($family, '2026-12-03')]);
    }

    public function test_an_existing_guest_can_be_booked_but_not_a_merged_or_foreign_one(): void
    {
        $guest = Guest::factory()->for($this->hotel)->create();
        $merged = Guest::factory()->for($this->hotel)->create(['merged_into_guest_id' => $guest->id, 'merged_at' => now()]);
        $foreign = $this->inAnotherHotel(fn (Hotel $hotel) => Guest::factory()->for($hotel)->create());

        $this->post('/admin/bookings', $this->payload(['guest' => null, 'guest_id' => $merged->id]))->assertSessionHasErrors('guest_id');
        $this->post('/admin/bookings', $this->payload(['guest' => null, 'guest_id' => $foreign->id]))->assertSessionHasErrors('guest_id');
        $this->post('/admin/bookings', $this->payload(['guest' => null, 'guest_id' => $guest->id]))->assertSessionHasNoErrors();

        $this->assertSame($guest->id, Booking::query()->sole()->guest_id);
        $this->assertSame(3, Guest::query()->withoutGlobalScopes()->count(), 'no new guest');
    }

    public function test_restrictions_only_warn_and_the_booking_is_still_made(): void
    {
        $this->inHotel($this->hotel, fn () => (new DailyRate)->forceFill(['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-12-04', 'stop_sell' => true, 'min_stay' => 3])->save());

        $this->post('/admin/bookings', $this->payload(['rooms' => [$this->roomLine($this->roomOnly, '2026-12-04', '2026-12-05')]]))->assertSessionHasNoErrors();

        $this->assertSame(1, Booking::query()->count());
    }

    public function test_invalid_bookings_are_refused(): void
    {
        $other = RoomType::factory()->for($this->hotel)->create();
        $inactive = RoomType::factory()->for($this->hotel)->create(['is_active' => false]);
        $foreignPlan = $this->inAnotherHotel(fn (Hotel $hotel) => RatePlan::factory()->for(RoomType::factory()->for($hotel))->create());
        $line = fn (array $changes): array => ['rooms' => [[...$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-05'), ...$changes]]];

        $this->post('/admin/bookings', $this->payload(['source' => 'ota']))->assertSessionHasErrors('source');
        $this->post('/admin/bookings', $this->payload($line(['arrival' => '2026-09-30'])))->assertSessionHasErrors('rooms.0.arrival');
        $this->post('/admin/bookings', $this->payload($line(['departure' => '2026-12-03'])))->assertSessionHasErrors('rooms.0.departure');
        $this->post('/admin/bookings', $this->payload($line(['arrival' => '2028-09-28', 'departure' => '2028-10-01'])))->assertSessionHasErrors('rooms.0.departure');
        $this->post('/admin/bookings', $this->payload($line(['adults' => 3])))->assertSessionHasErrors('rooms.0.adults');
        $this->post('/admin/bookings', $this->payload($line(['children' => 2])))->assertSessionHasErrors('rooms.0.children');
        $this->post('/admin/bookings', $this->payload($line(['room_type_id' => $other->id])))->assertSessionHasErrors('rooms.0.rate_plan_id');
        $this->post('/admin/bookings', $this->payload($line(['room_type_id' => $inactive->id])))->assertSessionHasErrors('rooms.0.room_type_id');
        $this->post('/admin/bookings', $this->payload($line(['rate_plan_id' => $foreignPlan->id])))->assertSessionHasErrors('rooms.0.rate_plan_id');
        $this->post('/admin/bookings', $this->payload(['rooms' => []]))->assertSessionHasErrors('rooms');
        $this->post('/admin/bookings', $this->payload(['guest' => ['first_name' => '', 'last_name' => 'X']]))->assertSessionHasErrors('guest.first_name');
        $this->post('/admin/bookings', $this->payload(['arrival_time' => '25:00']))->assertSessionHasErrors('arrival_time');
        $this->assertSame(0, Booking::query()->count());

        $this->post('/admin/bookings', $this->payload($line(['arrival' => '2028-09-28', 'departure' => '2028-09-30'])))->assertSessionHasNoErrors();
        $this->assertSame(1, Booking::query()->count(), 'the last night of the two-year horizon can be sold');
    }

    public function test_the_confirmation_email_is_sent_after_the_booking_is_saved(): void
    {
        Notification::fake();

        $this->post('/admin/bookings', $this->payload(['send_confirmation' => true]))->assertSessionHasNoErrors();

        $booking = Booking::query()->sole();
        Notification::assertSentOnDemand(BookingConfirmation::class, function (BookingConfirmation $notification, array $channels, AnonymousNotifiable $notifiable) use ($booking): bool {
            return $notifiable->routes['mail'] === 'amina@example.com' && $notification->bookingId === $booking->id && $notification->afterCommit === true;
        });
        $this->assertNotNull($booking->confirmation_sent_at);
        $this->assertTrue(ActivityLog::query()->where('event', 'booking.confirmation_sent')->where('subject_id', $booking->id)->exists());

        $mail = (new BookingConfirmation($booking->id, $this->hotel->id))->toMail(new AnonymousNotifiable)->render();
        $this->assertStringContainsString('B-2026-00001', (string) $mail);
        $this->assertStringContainsString('330,000.00 TZS', (string) $mail);
    }

    public function test_no_email_is_sent_unless_asked_and_possible(): void
    {
        Notification::fake();

        $this->post('/admin/bookings', $this->payload(['send_confirmation' => false]))->assertSessionHasNoErrors();
        $this->post('/admin/bookings', $this->payload(['send_confirmation' => true, 'guest' => ['first_name' => 'No', 'last_name' => 'Email']]))->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_the_confirmation_can_be_sent_again_but_never_for_ota_bookings(): void
    {
        Notification::fake();
        $booking = $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-04')], ['guest' => ['first_name' => 'Asha', 'last_name' => 'Ali', 'email' => 'asha@example.com']]);
        $ota = Booking::factory()->ota()->for(Guest::factory()->for($this->hotel)->create(['email' => 'ota@example.com']))->create();
        $noEmail = $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-04')]);

        $this->from("/admin/bookings/{$booking->id}")->post("/admin/bookings/{$booking->id}/confirmation")->assertRedirect("/admin/bookings/{$booking->id}")->assertSessionHas('success');
        $this->post("/admin/bookings/{$ota->id}/confirmation")->assertSessionHas('error');
        $this->post("/admin/bookings/{$noEmail->id}/confirmation")->assertSessionHas('error');

        Notification::assertSentOnDemandTimes(BookingConfirmation::class, 1);
    }

    public function test_only_staff_who_manage_bookings_can_make_them(): void
    {
        $this->actingAsStaff(Role::Accountant, hotel: $this->hotel);
        $this->get('/admin/bookings/create')->assertForbidden();
        $this->post('/admin/bookings', $this->payload())->assertForbidden();
        $this->postJson('/admin/bookings/quote', ['rooms' => $this->payload()['rooms']])->assertForbidden();

        $this->actingAsStaff(Role::Housekeeping, hotel: $this->hotel);
        $this->post('/admin/bookings', $this->payload())->assertForbidden();

        $this->assertSame(0, Booking::query()->count());
    }
}
