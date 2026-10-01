<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\Guest;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A booking header only; tests that need rooms and nights use BookingService or the
 * MakesBookings helper (tests/Support), which keep nights and availability consistent.
 *
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    /**
     * guest_id comes first: hotel_id is taken from the guest.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'guest_id' => Guest::factory(),
            'hotel_id' => fn (array $attributes) => Guest::query()->withoutGlobalScopes()->whereKey($attributes['guest_id'])->value('hotel_id'),
            'number' => 'B-TEST-'.Str::upper(Str::random(8)),
            'source' => 'phone',
            'status' => 'confirmed',
            'arrival' => '2026-12-10',
            'departure' => '2026-12-12',
            'adults' => 2,
            'children' => 0,
            'infants' => 0,
            'currency' => 'TZS',
            'total_amount' => '0.00',
            'payment_collect' => 'hotel',
            'payment_status' => 'unpaid',
        ];
    }

    public function ota(string $otaName = 'Booking.com'): static
    {
        return $this->state(fn (): array => [
            'source' => 'ota',
            'ota_name' => $otaName,
            'ota_reservation_code' => (string) fake()->unique()->numerify('##########'),
            'channex_booking_id' => (string) Str::uuid(),
            'payment_collect' => 'ota',
            'payment_status' => 'prepaid_via_ota',
        ]);
    }
}
