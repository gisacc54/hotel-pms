<?php

namespace Tests\Support;

use App\Enums\Role;
use App\Http\Middleware\EnforceIdleTimeout;
use App\Models\Booking;
use App\Models\Hotel;
use App\Models\PaymentMethod;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\Billing\FolioStatement;
use App\Services\Billing\FolioStatements;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

/**
 * A hotel ready for billing tests (M4): TZS, a Double room type (rooms 101, 102) at one price a
 * night, cash, and today = Tue 1 Dec 2026, 10:00 in Dar es Salaam.
 */
trait MakesBills
{
    use MakesBookings;

    protected Hotel $hotel;

    protected User $staff;

    protected RatePlan $plan;

    protected PaymentMethod $cash;

    protected function setUpHotel(string $price = '118000.00', Role $role = Role::Admin): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 07:00:00', 'UTC'));
        $this->staff = $this->actingAsStaff($role);
        $this->hotel = $this->staff->hotel;
        $type = RoomType::factory()->for($this->hotel)->create(['name' => 'Double', 'code' => 'DBL']);
        Room::factory()->for($type)->create(['number' => '101']);
        Room::factory()->for($type)->create(['number' => '102']);
        $this->plan = $this->inHotel($this->hotel, fn (): RatePlan => RatePlan::factory()->for($type)->create(['name' => 'Room only', 'code' => 'RO', 'base_price' => $price]));
        $this->cash = PaymentMethod::factory()->for($this->hotel)->create(['name' => 'Cash', 'type' => 'cash']);
    }

    /**
     * Move the clock on, keeping the session alive (the idle timeout would log the user out).
     */
    protected function later(string $utc): void
    {
        $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));
        $this->withSession([EnforceIdleTimeout::SESSION_KEY => now()->getTimestamp()]);
    }

    protected function stay(string $arrival = '2026-12-01', string $departure = '2026-12-04', int $adults = 2): Booking
    {
        return $this->book($this->hotel, [$this->roomLine($this->plan, $arrival, $departure, $adults)], [
            'guest' => ['first_name' => 'Amina', 'last_name' => 'Juma', 'email' => 'amina@example.com'],
        ]);
    }

    /**
     * The booking's bills as the bill page receives them.
     *
     * @return list<array<string, mixed>>
     */
    protected function bills(Booking $booking): array
    {
        return array_map(fn (FolioStatement $statement): array => $statement->toArray(), $this->statements($booking));
    }

    /**
     * @return list<FolioStatement>
     */
    protected function statements(Booking $booking): array
    {
        return $this->inHotel($this->hotel, fn (): array => app(FolioStatements::class)->forBooking(Booking::query()->findOrFail($booking->id)));
    }

    /**
     * Pay on a bill (the main bill by default) as the current user.
     *
     * @param  array<string, mixed>  $data
     */
    protected function pay(Booking $booking, string $amount, array $data = []): TestResponse
    {
        return $this->post("/admin/bookings/{$booking->id}/payments", ['payment_method_id' => $this->cash->id, 'amount' => $amount, ...$data]);
    }
}
