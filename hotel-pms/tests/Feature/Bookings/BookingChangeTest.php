<?php

namespace Tests\Feature\Bookings;

use App\Enums\Role;
use App\Events\AvailabilityChanged;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomAssignment;
use App\Models\RoomBlock;
use App\Models\RoomType;
use App\Models\User;
use App\Services\Bookings\BookingNotChangeable;
use App\Services\Bookings\BookingService;
use App\Services\Inventory\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\MakesBookings;
use Tests\TestCase;

/**
 * FR-4.7 changing a booking (dates, rooms, types, plans, guests) with the price calculated again
 * and availability checked with its own nights free; FR-4.9 OTA bookings are read-only here.
 *
 * Dates: Thu 3 Dec 2026 is a weekday night; Fri 4 and Sat 5 Dec are weekend nights.
 */
class BookingChangeTest extends TestCase
{
    use MakesBookings;
    use RefreshDatabase;

    private User $receptionist;

    private Hotel $hotel;

    private RoomType $double;

    private RatePlan $roomOnly;

    /**
     * @var list<Room>
     */
    private array $rooms;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00:00', 'UTC'));
        $this->receptionist = $this->actingAsStaff(Role::Receptionist);
        $this->hotel = $this->receptionist->hotel;
        $this->double = RoomType::factory()->for($this->hotel)->create(['name' => 'Double', 'code' => 'DBL', 'max_adults' => 2]);
        $this->rooms = Room::factory()->for($this->double)->count(2)->create()->all();
        $this->roomOnly = $this->inHotel($this->hotel, fn () => RatePlan::factory()->for($this->double)->create(['code' => 'RO', 'base_price' => '150000.00', 'weekend_price' => '180000.00']));
    }

    private function available(RoomType $type, string $night): int
    {
        return $this->inHotel($this->hotel, fn (): int => app(AvailabilityService::class)->forRange(CarbonImmutable::parse($night), CarbonImmutable::parse($night), [$type->id])[$type->id][$night]['available']);
    }

    /**
     * @return array<string, mixed>
     */
    private function line(?BookingRoom $room, string $arrival, string $departure, int $adults = 2, ?RatePlan $plan = null): array
    {
        return [...$this->roomLine($plan ?? $this->roomOnly, $arrival, $departure, $adults), 'id' => $room?->id];
    }

    private function assign(BookingRoom $bookingRoom, Room $room, string $from, string $until): RoomAssignment
    {
        return $this->inHotel($this->hotel, function () use ($bookingRoom, $room, $from, $until): RoomAssignment {
            $assignment = new RoomAssignment;
            $assignment->forceFill(['room_id' => $room->id, 'kind' => 'booking', 'booking_room_id' => $bookingRoom->id, 'stay' => "[{$from},{$until})"])->save();

            return $assignment;
        });
    }

    public function test_a_booking_is_changed_and_priced_again(): void
    {
        $booking = $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-05')]);
        $room = BookingRoom::query()->sole();
        Event::fake([AvailabilityChanged::class]);

        $this->put("/admin/bookings/{$booking->id}", ['source' => 'email', 'rooms' => [$this->line($room, '2026-12-04', '2026-12-07', 1)]])
            ->assertRedirect("/admin/bookings/{$booking->id}")
            ->assertSessionHasNoErrors();

        $booking->refresh();
        $room->refresh();
        $this->assertSame(['2026-12-04', '2026-12-07', 1, '510000.00', 'email'], [$booking->arrival->toDateString(), $booking->departure->toDateString(), $booking->adults, $booking->total_amount, $booking->source->value]);
        $this->assertSame(['2026-12-04', '2026-12-07', 1, '510000.00'], [$room->arrival->toDateString(), $room->departure->toDateString(), $room->adults, $room->amount]);
        $this->assertSame(['2026-12-04' => '180000.00', '2026-12-05' => '180000.00', '2026-12-06' => '150000.00'], DB::table('booking_room_nights')->where('booking_room_id', $room->id)->orderBy('date')->pluck('price', 'date')->all());
        $this->assertSame([2, 1, 1, 2], [$this->available($this->double, '2026-12-03'), $this->available($this->double, '2026-12-04'), $this->available($this->double, '2026-12-06'), $this->available($this->double, '2026-12-07')]);
        $this->assertSame('B-2026-00001', $booking->number, 'the number never changes');

        Event::assertDispatched(AvailabilityChanged::class, fn (AvailabilityChanged $event): bool => [$event->from, $event->to, $event->reason] === ['2026-12-03', '2026-12-06', 'booking_modified']);
        $log = ActivityLog::query()->where('event', 'booking.modified')->sole();
        $this->assertSame(['DBL/RO 2026-12-03–2026-12-05 2+0 330000.00'], $log->old_values['rooms']);
        $this->assertSame(['DBL/RO 2026-12-04–2026-12-07 1+0 510000.00'], $log->new_values['rooms']);
    }

    public function test_rooms_are_added_and_removed_but_never_deleted(): void
    {
        $twin = RoomType::factory()->for($this->hotel)->create(['code' => 'TWN']);
        Room::factory()->for($twin)->create();
        $twinPlan = $this->inHotel($this->hotel, fn () => RatePlan::factory()->for($twin)->create(['code' => 'TW', 'base_price' => '90000.00']));
        $booking = $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-04'), $this->roomLine($this->roomOnly, '2026-12-03', '2026-12-04')]);
        [$first, $second] = BookingRoom::query()->orderBy('position')->get()->all();

        $this->put("/admin/bookings/{$booking->id}", ['rooms' => [$this->line($first, '2026-12-03', '2026-12-04'), $this->line(null, '2026-12-03', '2026-12-04', 2, $twinPlan)]])->assertSessionHasNoErrors();

        $this->assertSame([[1, 'active'], [2, 'cancelled'], [3, 'active']], BookingRoom::query()->orderBy('position')->get()->map(fn (BookingRoom $room): array => [$room->position, $room->status->value])->all());
        $this->assertSame([1, 0], [$this->available($this->double, '2026-12-03'), $this->available($twin, '2026-12-03')]);
        $this->assertSame('240000.00', $booking->fresh()->total_amount);
        $this->assertSame($second->id, BookingRoom::query()->where('status', 'cancelled')->value('id'));
    }

    public function test_a_change_into_full_nights_is_refused_and_nothing_changes(): void
    {
        $booking = $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-05')]);
        $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-05', '2026-12-06'), $this->roomLine($this->roomOnly, '2026-12-05', '2026-12-06')]);
        $room = BookingRoom::query()->where('booking_id', $booking->id)->sole();

        $this->from("/admin/bookings/{$booking->id}/edit")
            ->put("/admin/bookings/{$booking->id}", ['rooms' => [$this->line($room, '2026-12-03', '2026-12-06')]])
            ->assertRedirect("/admin/bookings/{$booking->id}/edit")
            ->assertSessionHasErrors(['rooms' => 'No Double left on: 2026-12-05.']);

        $this->assertSame('2026-12-05', $booking->fresh()->departure->toDateString());
        $this->assertSame(2, DB::table('booking_room_nights')->where('booking_room_id', $room->id)->count());
        $this->assertSame(0, ActivityLog::query()->where('event', 'booking.modified')->count());
    }

    public function test_the_booking_s_own_nights_count_as_free(): void
    {
        $booking = $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-05'), $this->roomLine($this->roomOnly, '2026-12-03', '2026-12-05')]);
        [$first, $second] = BookingRoom::query()->orderBy('position')->get()->all();

        $this->put("/admin/bookings/{$booking->id}", ['rooms' => [$this->line($first, '2026-12-04', '2026-12-06'), $this->line($second, '2026-12-04', '2026-12-06')]])->assertSessionHasNoErrors();

        $this->assertSame([2, 0, 0, 2], [$this->available($this->double, '2026-12-03'), $this->available($this->double, '2026-12-04'), $this->available($this->double, '2026-12-05'), $this->available($this->double, '2026-12-06')]);
    }

    public function test_an_assigned_room_is_kept_while_it_is_free_and_released_otherwise(): void
    {
        $booking = $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-05')]);
        $room = BookingRoom::query()->sole();
        $assignment = $this->assign($room, $this->rooms[0], '2026-12-03', '2026-12-05');

        $this->put("/admin/bookings/{$booking->id}", ['rooms' => [$this->line($room, '2026-12-04', '2026-12-06')]])->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-04', '2026-12-06'], $assignment->fresh()->bounds());
        $this->assertNull($assignment->fresh()->released_at);

        $this->inHotel($this->hotel, function (): void {
            $block = RoomBlock::query()->create(['first_night' => '2026-12-07', 'last_night' => '2026-12-07', 'reason' => 'Paint']);
            $blocked = new RoomAssignment;
            $blocked->forceFill(['room_id' => $this->rooms[0]->id, 'kind' => 'block', 'room_block_id' => $block->id, 'stay' => '[2026-12-07,2026-12-08)'])->save();
        });

        $this->put("/admin/bookings/{$booking->id}", ['rooms' => [$this->line($room, '2026-12-05', '2026-12-08')]])->assertSessionHasNoErrors();
        $this->assertNotNull($assignment->fresh()->released_at, 'the room is blocked on the 7th');
        $this->assertSame('booking_modified', $assignment->fresh()->release_reason);
    }

    public function test_ota_and_checked_in_bookings_keep_their_stay(): void
    {
        $ota = Booking::factory()->ota()->for(Guest::factory()->for($this->hotel))->create();
        $booking = $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-05')]);
        DB::table('bookings')->where('id', $booking->id)->update(['status' => 'checked_in']);
        $payload = ['rooms' => [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-04')]];

        $this->get("/admin/bookings/{$ota->id}/edit")->assertRedirect("/admin/bookings/{$ota->id}")->assertSessionHas('error', __('bookings.errors.ota_read_only'));
        $this->from("/admin/bookings/{$ota->id}")->put("/admin/bookings/{$ota->id}", $payload)->assertRedirect("/admin/bookings/{$ota->id}")->assertSessionHas('error', __('bookings.errors.ota_read_only'));
        $this->put("/admin/bookings/{$booking->id}", $payload)->assertSessionHas('error', 'Not possible for a booking that is Checked in.');

        $this->expectException(BookingNotChangeable::class);
        $this->inHotel($this->hotel, fn () => app(BookingService::class)->modify($ota, $payload, $this->receptionist));
    }

    public function test_arrival_time_and_notes_change_on_any_booking(): void
    {
        $ota = Booking::factory()->ota()->for(Guest::factory()->for($this->hotel))->create(['notes' => 'From the OTA']);

        $this->patch("/admin/bookings/{$ota->id}/details", ['arrival_time' => '21:15', 'notes' => ' From the OTA '])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame('21:15', $ota->fresh()->arrival_time);
        $log = ActivityLog::query()->where('event', 'booking.modified')->sole();
        $this->assertSame([['arrival_time' => null], ['arrival_time' => '21:15']], [$log->old_values, $log->new_values], 'only what changed');

        $this->patch("/admin/bookings/{$ota->id}/details", ['arrival_time' => '9pm'])->assertSessionHasErrors('arrival_time');
    }

    public function test_changes_need_bookings_manage_and_stay_in_the_hotel(): void
    {
        $booking = $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-05')]);
        $foreign = $this->inAnotherHotel(fn (Hotel $hotel) => Booking::factory()->for(Guest::factory()->for($hotel))->create());
        $room = BookingRoom::query()->sole();

        $this->get("/admin/bookings/{$foreign->id}/edit")->assertNotFound();
        $this->put("/admin/bookings/{$booking->id}", ['rooms' => [[...$this->line($room, '2026-12-03', '2026-12-05'), 'id' => 999999]]])->assertSessionHasErrors('rooms.0.id');

        $this->actingAsStaff(Role::Accountant, hotel: $this->hotel);
        $this->get("/admin/bookings/{$booking->id}/edit")->assertForbidden();
        $this->put("/admin/bookings/{$booking->id}", ['rooms' => [$this->line($room, '2026-12-03', '2026-12-04')]])->assertForbidden();
        $this->patch("/admin/bookings/{$booking->id}/details", ['notes' => 'x'])->assertForbidden();
    }
}
