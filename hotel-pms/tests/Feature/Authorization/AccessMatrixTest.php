<?php

namespace Tests\Feature\Authorization;

use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * FR-1.5 / PRD §7.1 acceptance (M1 part): each role reaches exactly the screens its permissions
 * allow; everything else is a 403 from the server, whatever the UI shows.
 */
class AccessMatrixTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var array<string, list<string>> URL => roles allowed (200)
     */
    private const SCREENS = [
        '/admin' => ['admin', 'manager', 'receptionist', 'housekeeping', 'accountant'],
        '/admin/profile' => ['admin', 'manager', 'receptionist', 'housekeeping', 'accountant'],
        '/admin/calendar' => ['admin', 'manager', 'receptionist', 'accountant'],
        '/admin/bookings' => ['admin', 'manager', 'receptionist', 'accountant'],
        '/admin/bookings/create' => ['admin', 'manager', 'receptionist'],
        '/admin/room-chart' => ['admin', 'manager', 'receptionist', 'accountant'],
        '/admin/guests' => ['admin', 'manager', 'receptionist', 'accountant'],
        '/admin/guests/create' => ['admin', 'manager', 'receptionist'],
        '/admin/settings/hotel' => ['admin'],
        '/admin/users' => ['admin'],
        '/admin/users/create' => ['admin'],
        '/admin/room-types' => ['admin', 'manager'],
        '/admin/room-types/create' => ['admin', 'manager'],
        '/admin/rooms' => ['admin', 'manager'],
        '/admin/rooms/create' => ['admin', 'manager'],
        '/admin/room-blocks' => ['admin', 'manager'],
        '/admin/room-blocks/create' => ['admin', 'manager'],
        '/admin/rate-plans' => ['admin', 'manager'],
        '/admin/rate-plans/create' => ['admin', 'manager'],
        '/admin/seasons' => ['admin', 'manager'],
        '/admin/seasons/create' => ['admin', 'manager'],
        '/admin/cancellation-policies' => ['admin', 'manager'],
        '/admin/cancellation-policies/create' => ['admin', 'manager'],
        '/admin/extras' => ['admin', 'manager'],
        '/admin/taxes' => ['admin'],
        '/admin/taxes/create' => ['admin'],
        '/admin/payment-methods' => ['admin'],
        '/admin/activity-log' => ['admin', 'manager', 'accountant'],
        '/admin/reports/end-of-day' => ['admin', 'manager', 'receptionist', 'accountant'],
        '/admin/reports/ota-payouts' => ['admin', 'manager', 'accountant'],
    ];

    /**
     * @return iterable<string, array{Role, string, int}>
     */
    public static function screens(): iterable
    {
        foreach (Role::cases() as $role) {
            foreach (self::SCREENS as $url => $allowed) {
                yield "{$role->value} {$url}" => [$role, $url, in_array($role->value, $allowed, true) ? 200 : 403];
            }
        }
    }

    #[DataProvider('screens')]
    public function test_role_access_to_screens(Role $role, string $url, int $status): void
    {
        $this->actingAsStaff($role);

        $this->get($url)->assertStatus($status);
    }

    public function test_writes_are_refused_to_roles_without_the_permission(): void
    {
        $receptionist = $this->actingAsStaff(Role::Receptionist);

        $this->post('/admin/room-types', ['name' => 'X', 'code' => 'X', 'max_adults' => 1, 'max_children' => 0])->assertForbidden();
        $this->put('/admin/settings/hotel', ['name' => 'Hacked'])->assertForbidden();
        $this->post('/admin/users', ['name' => 'X', 'email' => 'x@example.com', 'roles' => ['admin'], 'onboarding' => 'invitation'])->assertForbidden();

        $this->assertNotSame('Hacked', $receptionist->hotel->fresh()->name);
    }
}
