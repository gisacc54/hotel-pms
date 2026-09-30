<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\ActivityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * FR-1.3: a user deactivated while logged in is logged out on their next request.
 */
class EnsureUserIsActiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_deactivated_mid_session_is_logged_out(): void
    {
        $user = $this->actingAsStaff(Role::Receptionist);
        $this->get('/admin')->assertOk();

        $user->forceFill(['is_active' => false])->saveQuietly();

        $this->get('/admin')->assertRedirect('/admin/login')->assertSessionHas('error', __('auth.inactive'));
        $this->assertGuest();
        $this->assertTrue(ActivityLog::query()->withoutGlobalScopes()->where('event', 'auth.logout_forced')->where('subject_id', $user->id)->exists());
    }

    public function test_an_inertia_delete_from_a_deactivated_user_is_redirected_with_303(): void
    {
        $user = $this->actingAsStaff(Role::Manager);
        $user->forceFill(['is_active' => false])->saveQuietly();

        $this->withHeaders(['X-Inertia' => 'true'])
            ->delete('/admin/room-types/1')
            ->assertStatus(303)
            ->assertRedirect('/admin/login');
    }
}
