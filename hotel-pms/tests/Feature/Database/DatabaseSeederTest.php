<?php

namespace Tests\Feature\Database;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\GuestDocument;
use App\Models\Hotel;
use App\Models\PaymentMethod;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Tax;
use App\Models\User;
use App\Services\Calendar\CalendarGrid;
use App\Services\FrontDesk\TodayBoard;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoBookingsSeeder;
use Database\Seeders\DemoRatesSeeder;
use Database\Seeders\DemoRoomTypesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * `php artisan migrate --seed`: one hotel and its first admin, safe to run again.
 */
class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedAndCaptureOutput(): string
    {
        Artisan::call('db:seed', ['--force' => true]);

        return Artisan::output();
    }

    public function test_seeding_creates_the_hotel_and_an_admin_with_a_password_shown_once(): void
    {
        config([
            'pms.default_hotel' => ['name' => 'Seeded Lodge', 'timezone' => 'Africa/Dar_es_Salaam', 'currency' => 'tzs', 'locale' => 'en-GB'],
            'pms.admin' => ['name' => 'Administrator', 'email' => 'admin@hotel-pms.test', 'password' => ''],
        ]);

        $output = $this->seedAndCaptureOutput();

        $hotel = Hotel::query()->sole();
        $this->assertSame('Seeded Lodge', $hotel->name);
        $this->assertSame('TZS', $hotel->currency);
        $this->assertNull($hotel->channex_property_id);

        $admin = User::query()->sole();
        $this->assertSame($hotel->id, $admin->hotel_id);
        $this->assertTrue($admin->hasRole(Role::Admin));
        $this->assertTrue($admin->is_active);

        $this->assertSame(1, preg_match('/Generated password[^:]*: (\S+)/', $output, $matches));
        $this->assertTrue(Hash::check($matches[1], $admin->password));
        $this->assertGreaterThanOrEqual(20, strlen($matches[1]));

        // Seeding writes no activity log and, outside the local environment, no demo data.
        $this->assertSame(0, ActivityLog::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, RoomType::query()->withoutGlobalScopes()->count());

        $again = $this->seedAndCaptureOutput();
        $this->assertSame(1, Hotel::query()->count());
        $this->assertSame(1, User::query()->count());
        $this->assertStringNotContainsString('Generated password', $again);
    }

    public function test_a_configured_password_is_used_and_never_printed(): void
    {
        config(['pms.admin' => ['name' => 'Boss', 'email' => 'boss@example.com', 'password' => 'Configured2026']]);

        $output = $this->seedAndCaptureOutput();

        $this->assertStringNotContainsString('Configured2026', $output);
        $this->assertTrue(Hash::check('Configured2026', User::query()->sole()->password));
    }

    public function test_no_admin_is_created_without_an_email(): void
    {
        config(['pms.admin' => ['name' => 'Administrator', 'email' => '', 'password' => '']]);

        $output = $this->seedAndCaptureOutput();

        $this->assertSame(1, Hotel::query()->count());
        $this->assertSame(0, User::query()->count());
        $this->assertStringContainsString('PMS_ADMIN_EMAIL', $output);
    }

    public function test_the_demo_rates_are_consistent_and_added_once(): void
    {
        config(['pms.admin.email' => '']);
        $this->seedAndCaptureOutput();
        $this->seed(DemoRoomTypesSeeder::class);

        $this->seed(DemoRatesSeeder::class);
        $this->seed(DemoRatesSeeder::class);

        $hotel = Hotel::query()->sole();
        [$rooms, $plans, $derived, $taxes, $methods] = $this->inHotel($hotel, fn (): array => [
            Room::query()->count(),
            RatePlan::query()->count(),
            RatePlan::query()->whereNotNull('parent_rate_plan_id')->count(),
            Tax::query()->count(),
            PaymentMethod::query()->count(),
        ]);

        $this->assertSame([10, 5, 2, 2, 4], [$rooms, $plans, $derived, $taxes, $methods]);

        $grid = $this->inHotel($hotel, fn () => app(CalendarGrid::class)->build(now()->startOfDay()->toImmutable(), now()->startOfDay()->addDays(6)->toImmutable()));
        $this->assertCount(3, $grid['types']);
    }

    public function test_the_demo_bookings_fill_today_and_are_added_once(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'UTC'));
        config(['pms.admin.email' => '']);
        $this->seedAndCaptureOutput();
        $hotel = Hotel::query()->sole();
        $this->staff(Role::Admin, hotel: $hotel);
        $this->seed(DemoRoomTypesSeeder::class);
        $this->seed(DemoRatesSeeder::class);

        $this->seed(DemoBookingsSeeder::class);
        $this->seed(DemoBookingsSeeder::class);

        $statuses = $this->inHotel($hotel, fn () => Booking::query()->orderBy('id')->pluck('status')->map->value->all());
        $this->assertSame(['checked_in', 'checked_in', 'confirmed', 'confirmed', 'confirmed', 'confirmed', 'cancelled'], $statuses);

        $today = $this->inHotel($hotel, fn (): array => app(TodayBoard::class)->bookings());
        $this->assertSame(['arrivals' => 2, 'arrivals_done' => 0, 'departures' => 1, 'departures_done' => 0, 'in_house' => 2, 'in_house_guests' => 4], $today['counts']);
        $this->assertSame(1, GuestDocument::query()->withoutGlobalScopes()->where('number_last4', '4567')->count());
    }

    public function test_the_demo_room_types_are_added_once(): void
    {
        config(['pms.admin.email' => '']);
        $this->seedAndCaptureOutput();

        $this->seed(DemoRoomTypesSeeder::class);
        $this->seed(DemoRoomTypesSeeder::class);

        $hotel = Hotel::query()->sole();
        $codes = $this->inHotel($hotel, fn () => RoomType::query()->orderBy('sort_order')->pluck('code')->all());
        $this->assertSame(['DBL', 'TWN', 'FAM'], $codes);
    }
}
