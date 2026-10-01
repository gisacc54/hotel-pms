<?php

namespace Tests\Feature\Bookings;

use App\Enums\Role;
use App\Models\Booking;
use App\Models\DailyRate;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\RatePlan;
use App\Models\RatePlanOccupancyOption;
use App\Models\RateSeason;
use App\Models\RateSeasonPrice;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Tax;
use App\Models\User;
use App\Services\Bookings\QuoteService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesBookings;
use Tests\TestCase;

/**
 * The booking price (FR-4.1, FR-4.7, FR-2.5–2.10): nightly prices from the rates (seasons,
 * weekends, occupancy), taxes, totals; restrictions warn, missing availability is an error.
 *
 * Dates: Thu 3 Dec 2026 is a weekday night; Fri 4 and Sat 5 Dec are weekend nights.
 */
class QuoteTest extends TestCase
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
        $this->double = RoomType::factory()->for($this->hotel)->create(['name' => 'Double', 'code' => 'DBL', 'max_adults' => 3]);
        Room::factory()->for($this->double)->create();
        $this->roomOnly = $this->inHotel($this->hotel, fn () => RatePlan::factory()->for($this->double)->create(['base_price' => '150000.00', 'weekend_price' => '180000.00']));
    }

    /**
     * @return array<string, mixed>
     */
    private function quote(array $rooms): array
    {
        return $this->postJson('/admin/bookings/quote', ['rooms' => $rooms])->assertOk()->json();
    }

    public function test_nightly_prices_follow_the_rates_calendar(): void
    {
        $this->inHotel($this->hotel, function (): void {
            $season = RateSeason::factory()->for($this->hotel)->create(['first_night' => '2026-12-05', 'last_night' => '2026-12-31']);
            (new RateSeasonPrice)->forceFill(['rate_season_id' => $season->id, 'rate_plan_id' => $this->roomOnly->id, 'price' => '200000.00', 'weekend_price' => '240000.00'])->save();
            (new DailyRate)->forceFill(['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-12-06', 'price' => '99000.50'])->save();
        });

        $quote = $this->quote([$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-08')]);

        $this->assertSame(
            ['2026-12-03' => '150000.00', '2026-12-04' => '180000.00', '2026-12-05' => '240000.00', '2026-12-06' => '99000.50', '2026-12-07' => '200000.00'],
            array_column($quote['rooms'][0]['nights'], 'price', 'date'),
        );
        $this->assertSame(['869000.50', '869000.50', 'TZS', true, []], [$quote['amount'], $quote['total'], $quote['currency'], $quote['bookable'], $quote['errors']]);
    }

    public function test_per_occupancy_plans_price_the_number_of_adults(): void
    {
        $this->roomOnly->update(['pricing_mode' => 'per_occupancy', 'weekend_price' => null]);
        $this->inHotel($this->hotel, function (): void {
            foreach ([[1, false, 'percent', '-20'], [2, true, null, null], [3, false, 'amount', '30000']] as [$adults, $primary, $type, $value]) {
                (new RatePlanOccupancyOption)->forceFill(['rate_plan_id' => $this->roomOnly->id, 'adults' => $adults, 'is_primary' => $primary, 'adjust_type' => $type, 'adjust_value' => $value])->save();
            }
        });

        $prices = fn (int $adults): string => $this->quote([$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-04', $adults)])['amount'];

        $this->assertSame(['120000.00', '150000.00', '180000.00'], [$prices(1), $prices(2), $prices(3)]);
    }

    public function test_taxes_included_and_added_are_shown_with_the_total(): void
    {
        Tax::factory()->for($this->hotel)->percent('18', inclusive: true)->create(['name' => 'VAT']);
        Tax::factory()->for($this->hotel)->fixed('2000.00', 'per_person_night')->create(['name' => 'City levy']);

        $quote = $this->quote([$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-05', 2, 1)]);

        $this->assertSame('330000.00', $quote['amount']);
        $this->assertSame('50338.99', $quote['included_taxes'], 'per night, rounded: 22,881.36 + 27,457.63');
        $this->assertSame('12000.00', $quote['added_taxes'], '2,000 × 3 guests × 2 nights');
        $this->assertSame('342000.00', $quote['total']);
        $this->assertSame(['VAT', 'City levy'], array_column($quote['rooms'][0]['taxes']['lines'], 'name'));
    }

    public function test_restrictions_are_warnings_with_messages(): void
    {
        $this->roomOnly->update(['default_min_stay' => 3]);
        $this->inHotel($this->hotel, function (): void {
            (new DailyRate)->forceFill(['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-12-03', 'closed_to_arrival' => true])->save();
            (new DailyRate)->forceFill(['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-12-04', 'stop_sell' => true])->save();
            (new DailyRate)->forceFill(['rate_plan_id' => $this->roomOnly->id, 'date' => '2026-12-05', 'closed_to_departure' => true])->save();
        });

        $quote = $this->quote([$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-05')]);

        $this->assertTrue($quote['bookable']);
        $this->assertSame([
            ['code' => 'min_stay', 'params' => ['nights' => 3], 'message' => 'Minimum stay is 3 nights for this arrival.'],
            ['code' => 'closed_to_arrival', 'params' => ['date' => '2026-12-03'], 'message' => 'Closed to arrival on 2026-12-03.'],
            ['code' => 'closed_to_departure', 'params' => ['date' => '2026-12-05'], 'message' => 'Closed to departure on 2026-12-05.'],
            ['code' => 'stop_sell', 'params' => ['dates' => ['2026-12-04']], 'message' => 'Sales are stopped on: 2026-12-04.'],
        ], $quote['rooms'][0]['warnings']);
        $this->assertSame([], $this->quote([$this->roomLine($this->roomOnly, '2026-12-06', '2026-12-09')])['rooms'][0]['warnings']);
    }

    public function test_a_full_room_type_is_an_error_but_a_booking_being_changed_frees_its_own_nights(): void
    {
        $booking = $this->book($this->hotel, [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-05')]);

        $quote = $this->quote([$this->roomLine($this->roomOnly, '2026-12-04', '2026-12-06')]);
        $this->assertFalse($quote['bookable']);
        $this->assertSame([['code' => 'no_availability', 'params' => ['room_type_id' => $this->double->id, 'dates' => ['2026-12-04']], 'message' => 'No Double left on: 2026-12-04.']], $quote['errors']);

        $changing = $this->postJson('/admin/bookings/quote', ['booking_id' => $booking->id, 'rooms' => [$this->roomLine($this->roomOnly, '2026-12-04', '2026-12-06')]])->assertOk()->json();
        $this->assertTrue($changing['bookable']);

        $two = $this->inHotel($this->hotel, fn () => app(QuoteService::class)->quote([
            $this->roomLine($this->roomOnly, '2026-12-06', '2026-12-07'),
            $this->roomLine($this->roomOnly, '2026-12-06', '2026-12-07'),
        ]));
        $this->assertSame([['code' => 'no_availability', 'params' => ['room_type_id' => $this->double->id, 'dates' => ['2026-12-06']]]], $two->errors, 'two rooms of a type with one room');
    }

    public function test_the_quote_validates_its_input_and_ignores_other_hotels(): void
    {
        $foreign = $this->inAnotherHotel(fn (Hotel $hotel) => RatePlan::factory()->for(RoomType::factory()->for($hotel))->create());
        $foreignBooking = $this->inAnotherHotel(fn (Hotel $hotel) => Booking::factory()->for(Guest::factory()->for($hotel))->create());

        $this->postJson('/admin/bookings/quote', ['rooms' => [[...$this->roomLine($this->roomOnly, '2026-12-05', '2026-12-03')]]])->assertJsonValidationErrors('rooms.0.departure');
        $this->postJson('/admin/bookings/quote', ['rooms' => [$this->roomLine($foreign, '2026-12-03', '2026-12-05')]])->assertJsonValidationErrors(['rooms.0.room_type_id', 'rooms.0.rate_plan_id']);
        $this->postJson('/admin/bookings/quote', ['booking_id' => $foreignBooking->id, 'rooms' => [$this->roomLine($this->roomOnly, '2026-12-03', '2026-12-05')]])->assertJsonValidationErrors('booking_id');
    }
}
