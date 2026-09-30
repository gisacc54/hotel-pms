<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Http\Middleware\EnforceIdleTimeout;
use App\Models\ActivityLog;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * FR-1.1 staff login, NFR-8 password-guessing protection, FR-1.3 deactivated accounts.
 */
class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_login_page_renders_with_hotel_branding(): void
    {
        $user = $this->staff(Role::Admin);

        $this->get('/admin/login')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Login')
            ->where('hotel.name', $user->hotel->name)
            ->missing('hotel.currency')
            ->where('auth.user', null)
            ->has('translations.ui.auth.login_title'));
    }

    public function test_staff_can_log_in(): void
    {
        $user = $this->staff(Role::Receptionist, ['email' => 'asha@example.com']);
        $sessionBefore = session()->getId();

        $this->post('/admin/login', ['email' => 'asha@example.com', 'password' => 'password'])
            ->assertRedirect('/admin');

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($sessionBefore, session()->getId());
        $this->assertIsInt(session(EnforceIdleTimeout::SESSION_KEY));
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertTrue(ActivityLog::query()->withoutGlobalScopes()->where('event', 'auth.login')->where('user_id', $user->id)->exists());
    }

    public function test_the_email_match_is_case_insensitive(): void
    {
        $user = $this->staff(Role::Receptionist, ['email' => 'asha@example.com']);

        $this->post('/admin/login', ['email' => 'ASHA@Example.COM', 'password' => 'password'])->assertRedirect('/admin');

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_wrong_password_is_rejected_and_logged_for_the_account(): void
    {
        $user = $this->staff(Role::Receptionist, ['email' => 'asha@example.com']);

        $this->from('/admin/login')
            ->post('/admin/login', ['email' => 'asha@example.com', 'password' => 'wrong-password'])
            ->assertRedirect('/admin/login')
            ->assertSessionHasErrors(['email' => __('auth.failed')]);

        $this->assertGuest();
        $this->assertTrue(ActivityLog::query()->withoutGlobalScopes()->where('event', 'auth.login_failed')->where('subject_id', $user->id)->exists());
    }

    public function test_an_unknown_email_gets_the_same_message_and_writes_no_log(): void
    {
        $this->from('/admin/login')
            ->post('/admin/login', ['email' => 'nobody@example.com', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);

        $this->assertSame(0, ActivityLog::query()->withoutGlobalScopes()->where('event', 'auth.login_failed')->count());
    }

    public function test_a_deactivated_account_cannot_log_in(): void
    {
        $this->staff(Role::Admin, ['email' => 'old@example.com', 'is_active' => false]);

        $this->from('/admin/login')
            ->post('/admin/login', ['email' => 'old@example.com', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => __('auth.inactive')]);

        $this->assertGuest();
    }

    public function test_the_sixth_attempt_is_throttled_even_with_the_right_password(): void
    {
        Event::fake([Lockout::class]);
        $this->staff(Role::Receptionist, ['email' => 'asha@example.com']);
        RateLimiter::clear('asha@example.com|127.0.0.1');

        foreach (range(1, 5) as $attempt) {
            $this->post('/admin/login', ['email' => 'asha@example.com', 'password' => 'wrong-password']);
        }

        $this->from('/admin/login')
            ->post('/admin/login', ['email' => 'asha@example.com', 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        Event::assertDispatched(Lockout::class);
        $this->assertStringContainsString('Too many login attempts', session('errors')->first('email'));
    }

    public function test_remember_me_is_never_honoured(): void
    {
        $this->staff(Role::Receptionist, ['email' => 'asha@example.com']);

        $response = $this->post('/admin/login', ['email' => 'asha@example.com', 'password' => 'password', 'remember' => '1']);

        foreach ($response->headers->getCookies() as $cookie) {
            $this->assertStringNotContainsString('remember_web', $cookie->getName());
        }
    }

    public function test_guests_are_sent_to_the_login_page_and_staff_away_from_it(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/room-types')->assertRedirect('/admin/login');

        $this->actingAsStaff(Role::Receptionist);

        $this->get('/admin/login')->assertRedirect('/admin');
    }
}
