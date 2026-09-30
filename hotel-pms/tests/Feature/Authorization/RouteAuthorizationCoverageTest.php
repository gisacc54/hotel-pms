<?php

namespace Tests\Feature\Authorization;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

/**
 * NFR-7: every admin route is protected on the server. Authenticated routes run
 * auth → active → idle → pw and, unless open to all staff, a `can:` permission check;
 * guest routes run `guest`. A new route without these fails here.
 */
class RouteAuthorizationCoverageTest extends TestCase
{
    /**
     * Authenticated routes every staff member may open.
     *
     * @var list<string>
     */
    private const ANY_STAFF = ['admin.dashboard', 'admin.logout', 'admin.profile.show', 'admin.profile.password.update', 'admin.fallback'];

    /**
     * @var list<string>
     */
    private const GUEST = [
        'admin.login', 'admin.login.store', 'admin.password.request', 'admin.password.email',
        'admin.password.reset', 'admin.password.store', 'admin.invitation.show', 'admin.invitation.store',
    ];

    public function test_every_admin_route_is_guarded(): void
    {
        $routes = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => str_starts_with((string) $route->getName(), 'admin.'));

        $this->assertGreaterThan(20, $routes->count());

        foreach ($routes as $route) {
            $name = $route->getName();
            $middleware = $route->gatherMiddleware();

            if (in_array($name, self::GUEST, true)) {
                $this->assertContains('guest', $middleware, "{$name} must be guest-only.");

                continue;
            }

            foreach (['auth', 'active', 'idle', 'pw'] as $required) {
                $this->assertContains($required, $middleware, "{$name} is missing {$required}.");
            }

            if (! in_array($name, self::ANY_STAFF, true)) {
                $this->assertNotEmpty(
                    array_filter($middleware, fn ($m): bool => is_string($m) && str_starts_with($m, 'can:')),
                    "{$name} has no can: permission check.",
                );
            }
        }
    }

    public function test_there_is_no_route_to_delete_staff_accounts(): void
    {
        $this->assertFalse(RouteFacade::has('admin.users.destroy'));
    }
}
