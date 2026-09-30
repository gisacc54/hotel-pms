<?php

namespace Tests\Feature\Users;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Hotel;
use App\Models\User;
use App\Notifications\StaffInvitation;
use App\Services\StaffUserRuleViolation;
use App\Services\StaffUserService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * FR-1.3 / FR-1.4: admins create, edit, deactivate and reactivate staff accounts; never delete.
 */
class StaffUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_index_lists_only_this_hotels_staff_and_filters(): void
    {
        $other = Hotel::factory()->create();
        $this->staff(Role::Receptionist, ['name' => 'Other Hotel Person', 'email' => 'other@example.com'], $other);

        // Fixed emails: a random one could contain "asha" (e.g. natasha@…) and break the search.
        $admin = $this->actingAsStaff(Role::Admin, ['name' => 'Amina Admin', 'email' => 'amina@example.com']);
        $this->staff(Role::Receptionist, ['name' => 'Asha Reception', 'email' => 'asha@example.com'], $admin->hotel);
        $this->staff(Role::Housekeeping, ['name' => 'Baraka Clean', 'email' => 'baraka@example.com', 'is_active' => false], $admin->hotel);

        $this->get('/admin/users')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Users/Index')
            ->has('users.data', 3)
            ->where('perPage.value', '15')
            ->has('roleOptions', 5));

        $this->get('/admin/users?search=ASHA&per_page=25')->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.email', 'asha@example.com')
            ->where('filters.per_page', '25'));

        $this->get('/admin/users?role=housekeeping')->assertInertia(fn (Assert $page) => $page->has('users.data', 1));
        $this->get('/admin/users?status=inactive')->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.status', 'inactive'));
        $this->get('/admin/users?sort=password&dir=asc')->assertOk();
    }

    public function test_creating_a_user_sends_an_invitation_and_never_logs_the_password(): void
    {
        Notification::fake();
        $this->actingAsStaff(Role::Admin);

        $this->post('/admin/users', [
            'name' => 'Neema Ally', 'email' => ' Neema@Example.com ', 'roles' => ['receptionist', 'accountant'], 'onboarding' => 'invitation',
        ])->assertRedirect('/admin/users')->assertSessionHas('success');

        $user = User::query()->where('email', 'Neema@Example.com')->sole();
        $this->assertSame(['receptionist', 'accountant'], $user->roles->map->value->all());
        Notification::assertSentTo($user, StaffInvitation::class);

        $log = ActivityLog::query()->where('event', 'user.created')->where('subject_id', $user->id)->sole();
        $this->assertArrayNotHasKey('password', $log->new_values);
        $this->assertSame(['receptionist', 'accountant'], $log->new_values['roles']);
        $this->assertTrue(ActivityLog::query()->where('event', 'auth.invitation_sent')->where('subject_id', $user->id)->exists());
    }

    public function test_validation_rules_for_accounts(): void
    {
        $other = Hotel::factory()->create();
        $this->staff(Role::Receptionist, ['email' => 'taken@example.com'], $other);
        $this->actingAsStaff(Role::Admin);

        $base = ['name' => 'X', 'email' => 'new@example.com', 'roles' => ['receptionist'], 'onboarding' => 'invitation'];

        $this->from('/admin/users/create')->post('/admin/users', [...$base, 'email' => 'TAKEN@example.com'])->assertSessionHasErrors('email');
        $this->from('/admin/users/create')->post('/admin/users', [...$base, 'roles' => []])->assertSessionHasErrors('roles');
        $this->from('/admin/users/create')->post('/admin/users', [...$base, 'roles' => ['superuser']])->assertSessionHasErrors('roles.0');
        $this->from('/admin/users/create')->post('/admin/users', [...$base, 'roles' => ['admin', 'admin']])->assertSessionHasErrors('roles.0');
        $this->from('/admin/users/create')->post('/admin/users', [...$base, 'onboarding' => 'magic'])->assertSessionHasErrors('onboarding');
    }

    public function test_updating_roles_and_protecting_admins(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);
        $receptionist = $this->staff(Role::Receptionist, [], $admin->hotel);

        $this->put("/admin/users/{$receptionist->id}", ['name' => 'Renamed', 'email' => $receptionist->email, 'roles' => ['manager']])
            ->assertRedirect('/admin/users');
        $this->assertTrue($receptionist->fresh()->hasRole(Role::Manager));

        $this->from("/admin/users/{$admin->id}/edit")
            ->put("/admin/users/{$admin->id}", ['name' => $admin->name, 'email' => $admin->email, 'roles' => ['manager']])
            ->assertSessionHasErrors(['roles' => __('users.errors.cannot_remove_own_admin')]);
        $this->assertTrue($admin->fresh()->hasRole(Role::Admin));
    }

    public function test_the_last_active_admin_keeps_the_admin_role(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);
        $otherAdmin = $this->staff(Role::Admin, [], $admin->hotel);

        // With two admins, one may be demoted…
        $this->put("/admin/users/{$otherAdmin->id}", ['name' => $otherAdmin->name, 'email' => $otherAdmin->email, 'roles' => ['manager']])
            ->assertSessionHasNoErrors();

        // …a deactivated admin does not count as the last admin's backup.
        $inactiveAdmin = $this->staff(Role::Admin, ['is_active' => false], $admin->hotel);
        $this->assertSame(1, User::query()->where('hotel_id', $admin->hotel_id)->where('is_active', true)->withRole(Role::Admin)->count());
        $this->put("/admin/users/{$inactiveAdmin->id}", ['name' => $inactiveAdmin->name, 'email' => $inactiveAdmin->email, 'roles' => ['manager']])
            ->assertSessionHasNoErrors();
    }

    public function test_deactivation_rules_and_immediate_logout(): void
    {
        config(['session.driver' => 'database']);
        $admin = $this->actingAsStaff(Role::Admin);
        $receptionist = $this->staff(Role::Receptionist, [], $admin->hotel);
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $receptionist->id, 'payload' => '', 'last_activity' => time()]);

        $this->from('/admin/users')->patch("/admin/users/{$admin->id}/deactivate")
            ->assertSessionHas('error', __('users.errors.cannot_deactivate_self'));
        $this->assertTrue($admin->fresh()->is_active);

        $this->from('/admin/users')->patch("/admin/users/{$receptionist->id}/deactivate")
            ->assertRedirect('/admin/users')
            ->assertSessionHas('success');
        $this->assertFalse($receptionist->fresh()->is_active);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $receptionist->id)->count());

        $this->from('/admin/users')->patch("/admin/users/{$receptionist->id}/reactivate")->assertSessionHas('success');
        $this->assertTrue($receptionist->fresh()->is_active);
    }

    /**
     * Over HTTP only an active admin can manage staff, so another active admin always exists; the
     * last-admin rule is defense in depth for any other caller (future roles, commands).
     */
    public function test_the_service_never_leaves_the_hotel_without_an_active_admin(): void
    {
        $admin = $this->staff(Role::Admin);
        $manager = $this->staff(Role::Manager, [], $admin->hotel);
        $service = app(StaffUserService::class);

        $this->inHotel($admin->hotel, function () use ($service, $admin, $manager): void {
            try {
                $service->deactivate($admin, $manager);
                $this->fail('The last active admin was deactivated.');
            } catch (StaffUserRuleViolation $e) {
                $this->assertSame(__('users.errors.last_admin'), $e->getMessage());
            }

            try {
                $service->update($admin, ['name' => $admin->name, 'email' => $admin->email, 'roles' => ['manager']], $manager);
                $this->fail('The last active admin lost the Admin role.');
            } catch (ValidationException $e) {
                $this->assertSame(__('users.errors.last_admin'), $e->errors()['roles'][0]);
            }
        });

        $this->assertTrue($admin->fresh()->is_active);
        $this->assertTrue($admin->fresh()->hasRole(Role::Admin));
    }

    public function test_password_links(): void
    {
        Notification::fake();
        $admin = $this->actingAsStaff(Role::Admin);
        $invited = $this->staff(Role::Receptionist, ['password_changed_at' => null], $admin->hotel);
        $active = $this->staff(Role::Receptionist, [], $admin->hotel);

        $this->from('/admin/users')->post("/admin/users/{$invited->id}/password-link")->assertSessionHas('success');
        Notification::assertSentTo($invited, StaffInvitation::class);

        $this->from('/admin/users')->post("/admin/users/{$active->id}/password-link")->assertSessionHas('success');
        Notification::assertSentTo($active, ResetPassword::class);

        $this->from('/admin/users')->post("/admin/users/{$active->id}/password-link")->assertSessionHas('error', __('passwords.throttled'));
    }

    public function test_users_are_never_deleted_and_other_hotels_are_invisible(): void
    {
        $other = Hotel::factory()->create();
        $stranger = $this->staff(Role::Receptionist, [], $other);
        $admin = $this->actingAsStaff(Role::Admin);
        $colleague = $this->staff(Role::Receptionist, [], $admin->hotel);

        $this->delete("/admin/users/{$colleague->id}")->assertStatus(405);
        $this->assertModelExists($colleague);

        $this->get("/admin/users/{$stranger->id}/edit")->assertNotFound();
        $this->put("/admin/users/{$stranger->id}", ['name' => 'x', 'email' => 'x@example.com', 'roles' => ['admin']])->assertNotFound();
        $this->patch("/admin/users/{$stranger->id}/deactivate")->assertNotFound();
        $this->assertTrue($stranger->fresh()->is_active);
    }

    public function test_only_admins_manage_staff(): void
    {
        $manager = $this->actingAsStaff(Role::Manager);
        $colleague = $this->staff(Role::Receptionist, [], $manager->hotel);

        $this->get('/admin/users')->assertForbidden();
        $this->patch("/admin/users/{$colleague->id}/deactivate")->assertForbidden();
        $this->post("/admin/users/{$colleague->id}/password-link")->assertForbidden();
    }
}
