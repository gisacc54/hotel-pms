<?php

namespace Tests\Feature\Auth;

use App\Enums\Permission;
use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * FR-1.5 / NFR-7: the Gate answers every permission from the users' roles on the server.
 */
class GateTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_role_gets_exactly_its_permissions_through_the_gate(): void
    {
        foreach (Role::cases() as $role) {
            $user = $this->staff($role);

            foreach (Permission::cases() as $permission) {
                $this->assertSame(
                    in_array($permission, $role->permissions(), true),
                    $user->can($permission),
                    "{$role->value} / {$permission->value}",
                );
            }
        }
    }

    public function test_several_roles_add_up(): void
    {
        $user = $this->staff([Role::Receptionist, Role::Accountant]);

        $this->assertTrue($user->can(Permission::ManageBookings));
        $this->assertTrue($user->can(Permission::ViewReports));
        $this->assertTrue($user->can(Permission::ViewActivityLog));
        $this->assertFalse($user->can(Permission::ManageRoomTypes));
    }

    public function test_a_deactivated_admin_can_do_nothing(): void
    {
        $admin = $this->staff(Role::Admin, ['is_active' => false]);

        foreach (Permission::cases() as $permission) {
            $this->assertFalse($admin->can($permission), $permission->value);
        }
    }

    public function test_guests_are_denied(): void
    {
        $this->assertFalse(Gate::allows(Permission::ViewActivityLog->value));
    }
}
