<?php

namespace Tests\Feature\Acceptance;

use App\Enums\Role;
use App\Models\RatePlan;
use App\Models\RoomType;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * PRD §7.2 acceptance: "the admin sets up 3 room types, 20 rooms, 2 rate plans and a tourism
 * levy, and the calendar shows correct prices with tax" — done here through the same requests
 * the screens send.
 */
class HotelSetupAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_sets_up_the_hotel_and_the_calendar_shows_prices_with_tax(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-01 09:00:00', 'UTC'));
        $this->actingAsStaff(Role::Admin);

        foreach ([['Double', 'DBL', 2], ['Twin', 'TWN', 2], ['Family', 'FAM', 4]] as $order => [$name, $code, $adults]) {
            $this->post('/admin/room-types', ['name' => $name, 'code' => $code, 'max_adults' => $adults, 'max_children' => 2, 'sort_order' => $order])
                ->assertSessionHasNoErrors();
        }

        $types = RoomType::query()->pluck('id', 'code');

        foreach ([['DBL', 101, 108], ['TWN', 201, 208], ['FAM', 301, 304]] as [$code, $first, $last]) {
            $this->post('/admin/rooms/range', ['room_type_id' => $types[$code], 'first_number' => $first, 'last_number' => $last])->assertSessionHasNoErrors();
        }

        $this->post('/admin/rate-plans', [
            'room_type_id' => $types['DBL'], 'name' => 'Room only', 'code' => 'RO', 'meal_plan' => 'room_only',
            'price_source' => 'own', 'base_price' => '100000', 'weekend_price' => '120000', 'pricing_mode' => 'per_room',
        ])->assertSessionHasNoErrors();
        $roomOnly = RatePlan::query()->where('code', 'RO')->sole();

        $this->post('/admin/rate-plans', [
            'room_type_id' => $types['DBL'], 'name' => 'Bed & breakfast', 'code' => 'BB', 'meal_plan' => 'breakfast',
            'price_source' => 'derived', 'parent_rate_plan_id' => $roomOnly->id, 'derived_adjust_type' => 'amount', 'derived_adjust_value' => '15000',
        ])->assertSessionHasNoErrors();

        $this->post('/admin/taxes', ['name' => 'VAT', 'calculation' => 'percent', 'rate' => '18', 'is_inclusive' => true])->assertSessionHasNoErrors();
        $this->post('/admin/taxes', ['name' => 'Tourism levy', 'calculation' => 'fixed', 'amount' => '1500', 'basis' => 'per_person_night', 'is_inclusive' => false])
            ->assertSessionHasNoErrors();

        // Thursday 1 Oct is a weekday; Friday 2 Oct a weekend night. Levy: 1,500 × 2 adults.
        $this->get('/admin/calendar')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('grid.types', 3)
            ->where('grid.types.0.code', 'DBL')
            ->where('grid.types.0.available.0', 8)
            ->where('grid.types.1.available.0', 8)
            ->where('grid.types.2.available.0', 4)
            ->where('grid.types.0.plans.0.name', 'Bed & breakfast')
            ->where('grid.types.0.plans.0.price.0', '115000.00')
            ->where('grid.types.0.plans.0.price_with_tax.0', '118000.00')
            ->where('grid.types.0.plans.1.price.0', '100000.00')
            ->where('grid.types.0.plans.1.price_with_tax.0', '103000.00')
            ->where('grid.types.0.plans.1.price.1', '120000.00')
            ->where('grid.types.0.plans.1.price_with_tax.1', '123000.00')
            ->where('grid.types.0.plans.0.price.1', '135000.00'));

        $this->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('setup.room_type_count', 3)
            ->where('setup.room_count', 20)
            ->where('setup.rate_plan_count', 2)
            ->where('setup.tax_count', 2));
    }
}
