<?php

namespace Tests\Feature\Profile;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * FR-1.1 / NFR-8: every staff member can see their account and change their own password.
 */
class ProfilePasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_profile_page_shows_the_account(): void
    {
        $this->actingAsStaff([Role::Receptionist, Role::Accountant], ['name' => 'Asha Reception', 'email' => 'asha@example.com']);

        $this->get('/admin/profile')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Profile/Show')
            ->where('account.name', 'Asha Reception')
            ->where('account.email', 'asha@example.com')
            ->where('account.roles', [
                ['value' => 'receptionist', 'label' => Role::Receptionist->label()],
                ['value' => 'accountant', 'label' => Role::Accountant->label()],
            ])
            ->where('account.must_change_password', false)
            ->where('passwordMin', AppServiceProvider::PASSWORD_MIN));
    }

    public function test_staff_can_change_their_password_and_stay_logged_in(): void
    {
        $user = $this->actingAsStaff(Role::Housekeeping, ['password_changed_at' => now()->subYear()]);
        $changedBefore = $user->password_changed_at;

        $this->put('/admin/profile/password', [
            'current_password' => 'password', 'password' => 'NewSecret2026', 'password_confirmation' => 'NewSecret2026',
        ])->assertRedirect('/admin/profile')->assertSessionHas('success', __('flash.password_changed'));

        $user->refresh();
        $this->assertTrue(Hash::check('NewSecret2026', $user->password));
        $this->assertTrue($user->password_changed_at->greaterThan($changedBefore));

        $this->get('/admin')->assertOk();
        $this->assertAuthenticatedAs($user);

        $log = ActivityLog::query()->where('event', 'auth.password_changed')->sole();
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame($user->id, $log->subject_id);
        $this->assertStringNotContainsString('NewSecret2026', (string) json_encode($log->getAttributes()));
        $this->assertFalse(ActivityLog::query()->where('event', 'user.updated')->where('subject_id', $user->id)->exists());
    }

    public function test_other_sessions_end_after_a_password_change(): void
    {
        $user = $this->staff(Role::Receptionist);
        $oldHash = $user->password;
        $user->forceFill(['password' => 'NewSecret2026'])->saveQuietly();

        // A session that logged in with the old password.
        $this->actingAs($user)
            ->withSession(['password_hash_web' => Auth::guard('web')->hashPasswordForCookie($oldHash)])
            ->get('/admin')
            ->assertRedirect('/admin/login');

        $this->assertGuest();
    }

    public function test_the_current_password_and_the_password_rules_are_checked(): void
    {
        $user = $this->actingAsStaff(Role::Receptionist, ['password' => 'OldSecret2026']);
        $hash = $user->password;

        $cases = [
            'current_password' => ['current_password' => 'wrong-password', 'password' => 'NewSecret2026', 'password_confirmation' => 'NewSecret2026'],
            'password' => ['current_password' => 'OldSecret2026', 'password' => 'NewSecret2026', 'password_confirmation' => 'Different2026'],
        ];

        foreach ($cases as $field => $payload) {
            $this->from('/admin/profile')->put('/admin/profile/password', $payload)->assertSessionHasErrors($field);
        }

        $badPasswords = [
            'OldSecret2026',                  // the same as the current one
            'Short1',                         // under the minimum length
            'onlylettershere',                // no number
            str_repeat('ü', 36).'a1',         // 38 characters but 74 bytes (bcrypt ignores bytes after 72)
        ];

        foreach ($badPasswords as $password) {
            $this->from('/admin/profile')->put('/admin/profile/password', [
                'current_password' => 'OldSecret2026', 'password' => $password, 'password_confirmation' => $password,
            ])->assertSessionHasErrors('password');
        }

        $this->assertSame($hash, $user->fresh()->password);
        $this->assertFalse(ActivityLog::query()->where('event', 'auth.password_changed')->exists());
    }

    public function test_guests_cannot_change_a_password(): void
    {
        $this->put('/admin/profile/password', [
            'current_password' => 'password', 'password' => 'NewSecret2026', 'password_confirmation' => 'NewSecret2026',
        ])->assertRedirect('/admin/login');
    }
}
