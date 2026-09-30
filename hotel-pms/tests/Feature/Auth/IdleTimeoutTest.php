<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Http\Middleware\EnforceIdleTimeout;
use App\Models\ActivityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * FR-1.6: sessions time out after the hotel's idle period; background polls do not count.
 */
class IdleTimeoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_within_the_timeout_keeps_the_session(): void
    {
        $this->actingAsStaff(Role::Receptionist);

        $this->get('/admin')->assertOk();
        $this->travel(29)->minutes();
        $this->get('/admin')->assertOk();
        $this->travel(29)->minutes();
        $this->get('/admin')->assertOk();
    }

    public function test_idle_staff_are_logged_out_after_the_hotel_timeout(): void
    {
        $user = $this->actingAsStaff(Role::Receptionist);

        $this->get('/admin')->assertOk();
        $this->travel(31)->minutes();

        $this->get('/admin/room-types')
            ->assertRedirect('/admin/login')
            ->assertSessionHas('status', __('auth.idle_logout', ['minutes' => 30]));

        $this->assertGuest();
        $this->assertTrue(ActivityLog::query()->withoutGlobalScopes()->where('event', 'auth.session_timed_out')->where('subject_id', $user->id)->exists());
        $this->assertFalse(ActivityLog::query()->withoutGlobalScopes()->where('event', 'auth.logout')->exists());
    }

    public function test_the_hotels_own_timeout_is_used(): void
    {
        $user = $this->actingAsStaff(Role::Receptionist);
        $user->hotel->forceFill(['session_timeout_minutes' => 10])->save();
        $this->forgetHotelContext();

        $this->get('/admin')->assertOk();
        $this->travel(11)->minutes();

        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_background_polls_do_not_extend_the_session(): void
    {
        $this->actingAsStaff(Role::Receptionist);

        $this->get('/admin')->assertOk();
        $this->travel(20)->minutes();
        $this->withHeader(EnforceIdleTimeout::BACKGROUND_HEADER, '1')->get('/admin')->assertOk();
        $this->travel(11)->minutes();

        $this->withHeader(EnforceIdleTimeout::BACKGROUND_HEADER, '1')->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_a_timeout_above_the_session_lifetime_is_clamped(): void
    {
        config(['session.lifetime' => 60]);
        $user = $this->actingAsStaff(Role::Receptionist);
        $user->hotel->forceFill(['session_timeout_minutes' => 600])->save();
        $this->forgetHotelContext();

        $this->get('/admin')->assertOk();
        $this->travel(61)->minutes();

        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_an_inertia_put_after_the_timeout_is_redirected_with_303(): void
    {
        $this->actingAsStaff(Role::Admin);

        $this->get('/admin')->assertOk();
        $this->travel(31)->minutes();

        $this->withHeaders(['X-Inertia' => 'true'])
            ->put('/admin/settings/hotel', ['name' => 'x'])
            ->assertStatus(303)
            ->assertRedirect('/admin/login');
    }
}
