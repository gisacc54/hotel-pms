<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * FR-1.2 password reset by email link, without revealing which emails have accounts.
 */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_forgot_password_page_renders(): void
    {
        $this->get('/admin/forgot-password')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/ForgotPassword'));
    }

    public function test_an_active_user_receives_a_reset_link_to_the_admin_area(): void
    {
        Notification::fake();
        $user = $this->staff(Role::Receptionist, ['email' => 'asha@example.com']);

        $this->from('/admin/forgot-password')
            ->post('/admin/forgot-password', ['email' => 'asha@example.com'])
            ->assertRedirect('/admin/forgot-password')
            ->assertSessionHas('status', __('passwords.sent_generic'));

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $url = $notification->toMail($user)->actionUrl;

            return str_contains($url, '/admin/reset-password/') && str_contains($url, urlencode('asha@example.com'));
        });
        $this->assertTrue(ActivityLog::query()->withoutGlobalScopes()->where('event', 'auth.password_reset_requested')->exists());
    }

    public function test_unknown_and_deactivated_emails_get_the_same_answer_and_no_email(): void
    {
        Notification::fake();
        $inactive = $this->staff(Role::Receptionist, ['email' => 'old@example.com', 'is_active' => false]);

        foreach (['nobody@example.com', 'old@example.com'] as $email) {
            $this->from('/admin/forgot-password')
                ->post('/admin/forgot-password', ['email' => $email])
                ->assertSessionHas('status', __('passwords.sent_generic'));
        }

        Notification::assertNothingSent();
        $this->assertModelExists($inactive);
    }

    public function test_a_second_request_within_a_minute_sends_no_second_email(): void
    {
        Notification::fake();
        $user = $this->staff(Role::Receptionist, ['email' => 'asha@example.com']);

        $this->post('/admin/forgot-password', ['email' => 'asha@example.com']);
        $this->post('/admin/forgot-password', ['email' => 'asha@example.com']);

        Notification::assertSentToTimes($user, ResetPassword::class, 1);
    }

    public function test_the_reset_page_is_in_reset_mode_and_posts_to_the_reset_route(): void
    {
        $this->get('/admin/reset-password/some-token?email=asha@example.com')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Auth/ResetPassword')
            ->where('mode', 'reset')
            ->where('token', 'some-token')
            ->where('email', 'asha@example.com')
            ->where('submitUrl', route('admin.password.store')));
    }

    public function test_a_valid_token_resets_the_password(): void
    {
        $user = $this->staff(Role::Receptionist, ['email' => 'asha@example.com']);
        $token = Password::broker('users')->createToken($user);

        $this->post('/admin/reset-password', [
            'token' => $token,
            'email' => 'asha@example.com',
            'password' => 'NewSecret2026',
            'password_confirmation' => 'NewSecret2026',
        ])->assertRedirect('/admin/login')->assertSessionHas('success', __('passwords.reset'));

        $user->refresh();
        $this->assertTrue(Hash::check('NewSecret2026', $user->password));
        $this->assertNotNull($user->password_changed_at);
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $this->assertTrue(ActivityLog::query()->withoutGlobalScopes()->where('event', 'auth.password_reset')->where('subject_id', $user->id)->exists());
    }

    public function test_a_bad_or_expired_token_gets_one_generic_error(): void
    {
        $user = $this->staff(Role::Receptionist, ['email' => 'asha@example.com']);
        $token = Password::broker('users')->createToken($user);
        $payload = ['email' => 'asha@example.com', 'password' => 'NewSecret2026', 'password_confirmation' => 'NewSecret2026'];

        $this->from('/admin/reset-password/x')->post('/admin/reset-password', [...$payload, 'token' => 'wrong-token'])
            ->assertSessionHasErrors(['email' => __('passwords.token')]);

        $this->travel(61)->minutes();

        $this->from('/admin/reset-password/x')->post('/admin/reset-password', [...$payload, 'token' => $token])
            ->assertSessionHasErrors(['email' => __('passwords.token')]);

        $this->from('/admin/reset-password/x')->post('/admin/reset-password', [...$payload, 'email' => 'nobody@example.com', 'token' => $token])
            ->assertSessionHasErrors(['email' => __('passwords.token')]);
    }

    public function test_the_password_rules_are_enforced(): void
    {
        $user = $this->staff(Role::Receptionist, ['email' => 'asha@example.com']);
        $token = Password::broker('users')->createToken($user);

        foreach (['short1', 'onlyletterslong', '1234567890123', str_repeat('é', 40).'1a'] as $weak) {
            $this->from('/admin/reset-password/x')->post('/admin/reset-password', [
                'token' => $token, 'email' => 'asha@example.com', 'password' => $weak, 'password_confirmation' => $weak,
            ])->assertSessionHasErrors('password');
        }

        $this->assertTrue(Hash::check('password', User::query()->find($user->id)->password));
    }
}
