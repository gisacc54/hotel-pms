<?php

namespace Tests\Feature\Inertia;

use App\Enums\Role;
use App\Models\RoomType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Messages set with ->with('success'|'error'|'status') reach the next page as Inertia flash data
 * (shown as toasts in the admin and as banners on the login pages) exactly once.
 */
class FlashTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_saved_form_shows_its_message_once(): void
    {
        $this->actingAsStaff(Role::Manager);

        $this->followingRedirects()->post('/admin/room-types', [
            'name' => 'Standard Double', 'code' => 'DBL', 'max_adults' => 2, 'max_children' => 1,
            'max_infants' => 0, 'sort_order' => 1, 'is_active' => true,
        ])->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('RoomTypes/Index')
            ->hasFlash('success', __('flash.room_type_created', ['name' => 'Standard Double']))
            ->missingFlash('error'));

        $this->get('/admin/room-types')->assertInertia(fn (Assert $page) => $page->missingFlash('success'));
    }

    public function test_a_refused_action_shows_an_error(): void
    {
        $manager = $this->actingAsStaff(Role::Manager);
        $mapped = RoomType::factory()->for($manager->hotel)->create();
        $mapped->forceFill(['channex_room_type_id' => '994d1375-dbbd-4072-8724-b2ab32ce781b'])->save();

        $this->from('/admin/room-types')->followingRedirects()->delete("/admin/room-types/{$mapped->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('RoomTypes/Index')
                ->hasFlash('error', __('room_types.errors.mapped')));
    }

    public function test_the_login_page_explains_an_idle_logout(): void
    {
        $this->actingAsStaff(Role::Receptionist);
        $this->get('/admin')->assertOk();
        $this->travel(31)->minutes();

        $this->followingRedirects()->get('/admin/room-types')->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Login')
            ->hasFlash('status', __('auth.idle_logout', ['minutes' => 30])));
    }

    public function test_the_password_pages_show_their_outcome(): void
    {
        Notification::fake();
        $user = $this->staff(Role::Receptionist, ['email' => 'asha@example.com']);

        $this->from('/admin/forgot-password')->followingRedirects()
            ->post('/admin/forgot-password', ['email' => 'asha@example.com'])
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/ForgotPassword')
                ->hasFlash('status', __('passwords.sent_generic')));

        $token = Password::broker('users')->createToken($user);

        $this->followingRedirects()->post('/admin/reset-password', [
            'token' => $token, 'email' => 'asha@example.com', 'password' => 'NewSecret2026', 'password_confirmation' => 'NewSecret2026',
        ])->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Login')
            ->hasFlash('success', __('passwords.reset')));
    }

    public function test_an_accepted_invitation_is_confirmed_on_the_login_page(): void
    {
        $user = $this->staff(Role::Receptionist, ['email' => 'neema@example.com', 'password_changed_at' => null]);
        $token = Password::broker('invites')->createToken($user);

        $this->followingRedirects()->post('/admin/invitation', [
            'token' => $token, 'email' => 'neema@example.com', 'password' => 'MyOwnSecret1', 'password_confirmation' => 'MyOwnSecret1',
        ])->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Login')
            ->hasFlash('success', __('passwords.invitation_accepted')));
    }
}
