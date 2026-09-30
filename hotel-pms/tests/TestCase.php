<?php

namespace Tests;

use App\Enums\Role;
use App\Models\Hotel;
use App\Models\User;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Vite as ViteFacade;
use RuntimeException;
use Tests\Support\FakeVite;

abstract class TestCase extends BaseTestCase
{
    /**
     * Tests run on PostgreSQL (hotel_pms_test). Refuse any database whose name does not end in
     * "_test", so a cached or mistyped config can never wipe real data.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $default = $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$default}.database");

        if (! str_ends_with($database, '_test')) {
            throw new RuntimeException("Refusing to run tests against database [{$database}]: its name must end in _test.");
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        ViteFacade::clearResolvedInstance();
        $this->swap(Vite::class, new FakeVite);

        // Tests never call real services (Channex staging included): use Http::fake() with fixtures.
        Http::preventStrayRequests();
    }

    /**
     * A staff user with the given role(s), in $hotel or a new hotel.
     *
     * @param  Role|list<Role>  $roles
     * @param  array<string, mixed>  $attributes
     */
    protected function staff(Role|array $roles = Role::Receptionist, array $attributes = [], ?Hotel $hotel = null): User
    {
        $factory = User::factory()->withRoles(...(is_array($roles) ? $roles : [$roles]));

        if ($hotel !== null) {
            $factory = $factory->for($hotel);
        }

        // Reloaded so every column is present, like the user Laravel loads for a real session
        // (strict mode refuses to read attributes a model was never given).
        return $factory->create($attributes)->fresh();
    }

    /**
     * @param  Role|list<Role>  $roles
     * @param  array<string, mixed>  $attributes
     */
    protected function actingAsStaff(Role|array $roles = Role::Admin, array $attributes = [], ?Hotel $hotel = null): User
    {
        $user = $this->staff($roles, $attributes, $hotel);
        $this->actingAs($user);

        return $user;
    }

    /**
     * Run model queries in test code for a specific hotel (HTTP requests use the logged-in user's).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    protected function inHotel(Hotel|int $hotel, callable $callback): mixed
    {
        return app(CurrentHotel::class)->run($hotel, $callback);
    }

    /**
     * Create records for a new, other hotel while the test acts as a user of its own hotel
     * (writes for another hotel are refused outside its context: CrossHotelWrite).
     *
     * @template T
     *
     * @param  callable(Hotel): T  $callback
     * @return T
     */
    protected function inAnotherHotel(callable $callback): mixed
    {
        $hotel = Hotel::factory()->create();

        return $this->inHotel($hotel, fn () => $callback($hotel));
    }

    /**
     * The scoped CurrentHotel is not reset between requests inside one test; call this after
     * changing hotel settings when a following request must see fresh values.
     */
    protected function forgetHotelContext(): void
    {
        app(CurrentHotel::class)->forget();
    }

    /**
     * @return array<string, mixed>
     */
    protected function fixture(string $path): array
    {
        return json_decode((string) file_get_contents(base_path('tests/Fixtures/'.$path)), true, flags: JSON_THROW_ON_ERROR);
    }
}
