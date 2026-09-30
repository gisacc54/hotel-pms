<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * FR-1.3 for staff without email access: an admin sets a temporary password, and the user must
 * choose their own before using anything else.
 */
class TemporaryPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_temporary_password_user_must_change_it_before_using_the_system(): void
    {
        Notification::fake();
        $this->actingAsStaff(Role::Admin);

        $this->post('/admin/users', [
            'name' => 'Juma Said', 'email' => 'juma@example.com', 'roles' => ['housekeeping'],
            'onboarding' => 'temporary_password', 'temporary_password' => 'Temporary2026',
        ])->assertRedirect('/admin/users')->assertSessionHas('success');

        Notification::assertNothingSent();

        $this->post('/admin/logout');
        $this->post('/admin/login', ['email' => 'juma@example.com', 'password' => 'Temporary2026'])->assertRedirect('/admin');

        $this->get('/admin')->assertRedirect('/admin/profile')->assertSessionHas('status', __('auth.password_change_required'));
        $this->get('/admin/profile')->assertOk();

        $this->put('/admin/profile/password', [
            'current_password' => 'Temporary2026', 'password' => 'MyOwnSecret1', 'password_confirmation' => 'MyOwnSecret1',
        ])->assertRedirect('/admin/profile');

        $this->assertNotNull(User::query()->where('email', 'juma@example.com')->sole()->password_changed_at);
        $this->get('/admin')->assertOk();
    }

    public function test_a_temporary_password_is_required_and_must_follow_the_rules(): void
    {
        $this->actingAsStaff(Role::Admin);

        $this->from('/admin/users/create')->post('/admin/users', [
            'name' => 'Juma Said', 'email' => 'juma@example.com', 'roles' => ['housekeeping'], 'onboarding' => 'temporary_password',
        ])->assertSessionHasErrors('temporary_password');

        $this->from('/admin/users/create')->post('/admin/users', [
            'name' => 'Juma Said', 'email' => 'juma@example.com', 'roles' => ['housekeeping'],
            'onboarding' => 'temporary_password', 'temporary_password' => 'short',
        ])->assertSessionHasErrors('temporary_password');
    }
}
