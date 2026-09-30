<?php

namespace Tests\Feature\HotelScoping;

use App\Enums\Role;
use App\Models\CancellationPolicy;
use App\Models\Extra;
use App\Models\Hotel;
use App\Models\PaymentMethod;
use App\Models\RatePlan;
use App\Models\RateSeason;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Tax;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Rule 2 for every Milestone 2 record: another hotel's rooms, plans, seasons, policies, taxes,
 * extras and payment methods never bind, even for an admin (404), and cannot be changed.
 */
class RoomsAndRatesIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_other_hotels_records_are_invisible(): void
    {
        $theirs = $this->inAnotherHotel(function (Hotel $hotel): array {
            $type = RoomType::factory()->for($hotel)->create();

            return [
                'rooms' => Room::factory()->for($type)->create(),
                'rate-plans' => RatePlan::factory()->for($type)->create(),
                'seasons' => RateSeason::factory()->for($hotel)->create(),
                'cancellation-policies' => CancellationPolicy::factory()->for($hotel)->create(),
                'taxes' => Tax::factory()->for($hotel)->create(),
                'extras' => Extra::factory()->for($hotel)->create(),
                'payment-methods' => PaymentMethod::factory()->for($hotel)->create(),
            ];
        });

        $this->actingAsStaff(Role::Admin);

        foreach ($theirs as $path => $record) {
            $this->get("/admin/{$path}/{$record->id}/edit")->assertNotFound();
            $this->delete("/admin/{$path}/{$record->id}")->assertNotFound();
            $this->assertModelExists($record);
        }

        foreach (['rooms', 'rate-plans', 'seasons', 'cancellation-policies', 'taxes', 'extras', 'payment-methods'] as $path) {
            $this->get("/admin/{$path}")->assertOk();
        }
    }
}
