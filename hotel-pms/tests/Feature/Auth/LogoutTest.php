<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\ActivityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_log_out(): void
    {
        $user = $this->actingAsStaff(Role::Receptionist);

        $this->post('/admin/logout')->assertRedirect('/admin/login');

        $this->assertGuest();
        $this->assertTrue(session('inertia.clear_history'));
        $this->assertTrue(ActivityLog::query()->withoutGlobalScopes()->where('event', 'auth.logout')->where('user_id', $user->id)->exists());
    }
}
