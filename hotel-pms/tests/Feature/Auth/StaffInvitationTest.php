<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\User;
use App\Notifications\StaffInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * FR-1.3: new staff get an emailed invitation (72 h) to choose their own password.
 */
class StaffInvitationTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_invited_user_can_accept_from_the_email_link_and_log_in(): void
    {
        Notification::fake();
        $admin = $this->actingAsStaff(Role::Admin);

        $this->post('/admin/users', [
            'name' => 'Neema Ally', 'email' => 'neema@example.com', 'roles' => ['receptionist'], 'onboarding' => 'invitation',
        ])->assertRedirect('/admin/users');

        $invited = User::query()->where('email', 'neema@example.com')->sole();
        $this->assertSame($admin->hotel_id, $invited->hotel_id);
        $this->assertNull($invited->password_changed_at);

        $url = null;
        Notification::assertSentTo($invited, StaffInvitation::class, function (StaffInvitation $notification) use ($invited, &$url): bool {
            $url = $notification->toMail($invited)->actionUrl;

            return true;
        });
        $this->assertStringContainsString('/admin/invitation/', $url);

        // The invited user opens the link in a fresh (logged-out) browser.
        $this->post('/admin/logout');
        $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);

        $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Auth/ResetPassword')
            ->where('mode', 'invitation')
            ->where('email', 'neema@example.com')
            ->where('submitUrl', route('admin.invitation.store')));

        $token = basename(parse_url($url, PHP_URL_PATH));

        $this->post(route('admin.invitation.store'), [
            'token' => $token, 'email' => 'neema@example.com', 'password' => 'Welcome2026x', 'password_confirmation' => 'Welcome2026x',
        ])->assertRedirect('/admin/login')->assertSessionHas('success', __('passwords.invitation_accepted'));

        $this->assertNotNull($invited->fresh()->password_changed_at);
        $this->assertTrue(ActivityLog::query()->withoutGlobalScopes()->where('event', 'auth.invitation_accepted')->exists());

        $this->post('/admin/login', ['email' => 'neema@example.com', 'password' => 'Welcome2026x'])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($invited->fresh());
    }

    public function test_an_invitation_token_does_not_work_as_a_reset_token_and_expires_after_72_hours(): void
    {
        $invited = $this->staff(Role::Receptionist, ['email' => 'neema@example.com', 'password_changed_at' => null]);
        $token = Password::broker('invites')->createToken($invited);
        $payload = ['token' => $token, 'email' => 'neema@example.com', 'password' => 'Welcome2026x', 'password_confirmation' => 'Welcome2026x'];

        $this->from('/admin/reset-password/x')->post(route('admin.password.store'), $payload)->assertSessionHasErrors('email');

        $this->travel(73)->hours();

        $this->from('/admin/invitation/x')->post(route('admin.invitation.store'), $payload)->assertSessionHasErrors(['email' => __('passwords.token')]);
    }

    public function test_an_invitation_is_still_valid_after_two_days_and_survives_reset_token_cleanup(): void
    {
        $invited = $this->staff(Role::Receptionist, ['email' => 'neema@example.com', 'password_changed_at' => null]);
        $token = Password::broker('invites')->createToken($invited);

        $this->travel(2)->days();
        Artisan::call('auth:clear-resets', ['name' => 'users']);
        $this->assertSame(1, DB::table('staff_invitation_tokens')->count());

        $this->post(route('admin.invitation.store'), [
            'token' => $token, 'email' => 'neema@example.com', 'password' => 'Welcome2026x', 'password_confirmation' => 'Welcome2026x',
        ])->assertRedirect('/admin/login');
    }
}
