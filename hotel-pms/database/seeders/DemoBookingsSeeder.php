<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\Hotel;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\User;
use App\Services\Bookings\BookingCancellationService;
use App\Services\Bookings\BookingService;
use App\Services\Bookings\StayService;
use App\Support\Hotel\CurrentHotel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample bookings around today for local development (DatabaseSeeder calls it in the local
 * environment, after DemoRatesSeeder): guests in the house, arrivals and a departure today,
 * future stays, a cancellation and a room to clean, so Today and the room chart have something
 * to show. Made through the booking services, so prices, availability and the log agree. Skipped
 * when the hotel already has bookings.
 */
class DemoBookingsSeeder extends Seeder
{
    public function run(): void
    {
        $hotel = Hotel::query()->oldest('id')->first();
        $admin = $hotel === null ? null : User::query()->where('hotel_id', $hotel->id)->get()->first(fn (User $user): bool => $user->hasRole(Role::Admin));

        if ($hotel === null || $admin === null || Booking::query()->withoutGlobalScopes()->where('hotel_id', $hotel->id)->exists()) {
            return;
        }

        // The services rely on model events (hotel ids, the activity log); DatabaseSeeder turns them off.
        $dispatcher = Model::getEventDispatcher();
        $clock = Carbon::getTestNow();
        Model::setEventDispatcher(app('events'));

        try {
            app(CurrentHotel::class)->run($hotel, fn () => $this->seedBookings($hotel, $admin, $clock));
        } finally {
            $dispatcher === null ? Model::unsetEventDispatcher() : Model::setEventDispatcher($dispatcher);
            Carbon::setTestNow($clock);
        }
    }

    /**
     * @param  mixed  $clock  the current (test) time to return to after checking guests in "earlier"
     */
    private function seedBookings(Hotel $hotel, User $admin, mixed $clock): void
    {
        $plans = RatePlan::query()->with('roomType:id,code')->whereNull('parent_rate_plan_id')->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->groupBy(fn (RatePlan $plan): string => (string) $plan->roomType?->code);
        $rooms = Room::query()->where('is_active', true)->get()->keyBy('number');

        if (! $plans->has('DBL') || $rooms->isEmpty()) {
            return;
        }

        $today = CarbonImmutable::now($hotel->timezone)->startOfDay();
        $day = fn (int $offset): string => $today->addDays($offset)->toDateString();
        $plan = fn (string $code): RatePlan => ($plans->get($code) ?? $plans->get('DBL'))->first();
        $line = fn (string $code, int $from, int $to, int $adults = 2, int $children = 0): array => [
            'room_type_id' => $plan($code)->room_type_id, 'rate_plan_id' => $plan($code)->id,
            'arrival' => $day($from), 'departure' => $day($to), 'adults' => $adults, 'children' => $children,
        ];
        $book = fn (array $guest, array $rooms, array $extra = []): Booking => app(BookingService::class)->createDirect(['source' => 'phone', 'guest' => $guest, 'rooms' => $rooms, ...$extra], $admin);

        $inHouse = $book(['first_name' => 'Amina', 'last_name' => 'Juma', 'email' => 'amina.juma@example.com', 'phone' => '+255 712 345 678', 'nationality' => 'TZ'], [$line('DBL', -2, 2)], ['source' => 'walk_in']);
        $leaving = $book(['first_name' => 'Lukas', 'last_name' => 'Becker', 'email' => 'lukas.becker@example.com', 'nationality' => 'DE'], [$line('TWN', -1, 0)], ['source' => 'email']);
        $arriving = $book(['first_name' => 'Grace', 'last_name' => 'Mwakyusa', 'phone' => '+255 754 000 111', 'nationality' => 'TZ'], [$line('DBL', 0, 2)], ['arrival_time' => '14:30']);
        $book(['first_name' => 'Sofia', 'last_name' => 'Rossi', 'email' => 'sofia.rossi@example.com', 'nationality' => 'IT'], [$line('FAM', 0, 3, 2, 2)], ['source' => 'whatsapp', 'arrival_time' => '18:00', 'notes' => 'Baby cot, please.']);
        $book(['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john.smith@example.com', 'nationality' => 'GB'], [$line('TWN', 3, 7)], ['source' => 'email']);
        $book(['first_name' => 'Neema', 'last_name' => 'Mollel', 'phone' => '+255 765 222 333', 'nationality' => 'TZ'], [$line('DBL', 10, 12), $line('DBL', 10, 12, 1)]);
        $cancelled = $book(['first_name' => 'Pierre', 'last_name' => 'Martin', 'email' => 'pierre.martin@example.com', 'nationality' => 'FR'], [$line('DBL', 5, 6)], ['source' => 'email']);

        $stays = app(StayService::class);
        $checkIn = function (Booking $booking, string $number, string $passport, int $daysAgo) use ($stays, $admin, $rooms, $today, $clock): void {
            $room = $rooms->get($number);

            if ($room === null) {
                return;
            }

            Carbon::setTestNow($today->subDays($daysAgo)->setTime(14, 0)->setTimezone('UTC'));
            $guest = $booking->guest;
            $stays->checkIn($booking, [
                'guest' => $guest->only(['first_name', 'last_name', 'email', 'phone', 'nationality']),
                'document' => ['type' => 'passport', 'number' => $passport, 'issuing_country' => $guest->nationality, 'verified' => true],
                'rooms' => [BookingRoom::query()->where('booking_id', $booking->id)->value('id') => $room->id],
            ], $admin);
            Carbon::setTestNow($clock);
        };

        $checkIn($inHouse, '101', 'TZA1234567', 2);
        $checkIn($leaving, '201', 'C4F5G6H7J', 1);

        if ($rooms->has('102')) {
            $stays->assign(BookingRoom::query()->where('booking_id', $arriving->id)->sole(), $rooms->get('102'), $admin);
        }

        app(BookingCancellationService::class)->cancel($cancelled, 'Flight changed', false, $admin);

        if ($rooms->has('103')) {
            Room::query()->whereKey($rooms->get('103')->id)->update(['housekeeping_status' => 'dirty', 'housekeeping_changed_at' => now()]);
        }

    }
}
