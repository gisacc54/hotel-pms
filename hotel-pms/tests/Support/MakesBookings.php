<?php

namespace Tests\Support;

use App\Models\Booking;
use App\Models\Hotel;
use App\Models\RatePlan;
use App\Models\User;
use App\Services\Bookings\BookingService;

/**
 * Bookings made the way the front desk makes them (BookingService), so rooms, nightly prices and
 * availability always agree. BookingFactory alone only makes a booking header without rooms.
 */
trait MakesBookings
{
    /**
     * One booked room, in the shape of the booking form's rooms.* input.
     *
     * @return array{room_type_id: int, rate_plan_id: int, arrival: string, departure: string, adults: int, children: int}
     */
    protected function roomLine(RatePlan $plan, string $arrival, string $departure, int $adults = 2, int $children = 0): array
    {
        return [
            'room_type_id' => $plan->room_type_id,
            'rate_plan_id' => $plan->id,
            'arrival' => $arrival,
            'departure' => $departure,
            'adults' => $adults,
            'children' => $children,
        ];
    }

    /**
     * @param  list<array<string, int|string>>  $rooms  roomLine() values
     * @param  array<string, mixed>  $data  other booking fields (guest_id, guest, source, notes…)
     */
    protected function book(Hotel $hotel, array $rooms, array $data = [], ?User $actor = null): Booking
    {
        return $this->inHotel($hotel, fn (): Booking => app(BookingService::class)->createDirect([
            'source' => 'phone',
            ...(isset($data['guest_id']) ? [] : ['guest' => ['first_name' => 'Test', 'last_name' => 'Guest']]),
            ...$data,
            'rooms' => $rooms,
        ], $actor));
    }
}
