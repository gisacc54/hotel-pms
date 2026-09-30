<?php

namespace Tests\Feature\Errors;

use App\Enums\Role;
use App\Models\Hotel;
use App\Models\RoomType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Illuminate\View\View;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

/**
 * Admin errors render the styled Error page (with the layout's shared props and translations);
 * everything outside /admin keeps the framework's responses.
 */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_missing_or_foreign_record_shows_the_styled_404(): void
    {
        $theirs = RoomType::factory()->for(Hotel::factory())->create();
        $this->actingAsStaff(Role::Admin);
        $version = $this->get('/admin')->viewData('page')['version'];

        $urls = ['/admin/room-types/999999/edit', "/admin/room-types/{$theirs->id}/edit"];

        foreach ($urls as $url) {
            $this->get($url)->assertNotFound()->assertInertia(fn (Assert $page) => $page
                ->component('Error')
                ->where('status', 404)
                ->has('auth.user')
                ->has('hotel.name')
                ->has('translations.ui.errors.404.title'));
        }

        // Visits inside the app (XHR) get the same page as JSON.
        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $version]);

        foreach ($urls as $url) {
            $this->get($url)
                ->assertNotFound()
                ->assertHeader('X-Inertia', 'true')
                ->assertJsonPath('component', 'Error')
                ->assertJsonPath('props.status', 404);
        }
    }

    public function test_an_unknown_admin_url_shows_the_styled_404_to_staff_and_the_login_to_guests(): void
    {
        $this->get('/admin/no-such-page')->assertRedirect('/admin/login');

        $this->actingAsStaff(Role::Housekeeping);

        $this->get('/admin/no-such-page')->assertNotFound()->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('status', 404));
    }

    public function test_a_forbidden_screen_shows_the_styled_403_and_json_stays_json(): void
    {
        $this->actingAsStaff(Role::Housekeeping);

        $this->get('/admin/users')->assertForbidden()->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('status', 403)
            ->where('auth.permissions', ['housekeeping.update_room_status']));

        $this->getJson('/admin/users')->assertForbidden()->assertJsonStructure(['message']);
    }

    public function test_server_errors_show_the_styled_500_unless_debugging(): void
    {
        Exceptions::fake();
        Route::middleware(['web', 'auth'])->get('admin/test-server-error', fn () => throw new RuntimeException('Boom: internal detail'));
        $this->actingAsStaff(Role::Admin);

        config(['app.debug' => false]);
        $this->get('/admin/test-server-error')->assertStatus(500)
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 500))
            ->assertDontSee('internal detail');
        Exceptions::assertReported(RuntimeException::class);

        // While debugging, the framework's own page shows the error.
        config(['app.debug' => true]);
        $debugPage = $this->get('/admin/test-server-error')->assertStatus(500)->assertSee('Boom: internal detail');
        $this->assertNotAdminPage($debugPage);
    }

    public function test_an_expired_form_goes_back_with_a_message(): void
    {
        Route::middleware(['web', 'auth'])->post('admin/test-expired', fn () => throw new TokenMismatchException);
        $this->actingAsStaff(Role::Admin);

        $this->from('/admin/room-types/create')->post('/admin/test-expired')
            ->assertStatus(303)
            ->assertRedirect('/admin/room-types/create')
            ->assertSessionHas('error', __('ui.errors.page_expired'));
    }

    public function test_responses_outside_the_admin_are_untouched(): void
    {
        $this->actingAsStaff(Role::Admin);

        // The local disk refuses unsigned file URLs (403); a missing public page is a plain 404.
        $this->assertNotAdminPage($this->get('/storage/missing.png')->assertForbidden());
        $this->assertNotAdminPage($this->get('/no-such-page')->assertNotFound());
    }

    private function assertNotAdminPage(TestResponse $response): void
    {
        $view = $response->original;

        $this->assertFalse($view instanceof View && array_key_exists('page', $view->getData()), 'The styled Inertia error page was rendered.');
    }
}
