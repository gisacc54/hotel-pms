<?php

namespace Tests\Feature\Inertia;

use App\Enums\Role;
use App\Models\Hotel;
use App\Support\Translations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * What every page receives: the user and their permissions (display only, NFR-7), the hotel's
 * formatting settings, translations once, and never a secret.
 */
class SharedPropsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_pages_share_the_user_permissions_and_hotel(): void
    {
        $hotel = Hotel::factory()->create(['name' => 'Kilimanjaro Lodge', 'currency' => 'USD', 'timezone' => 'Africa/Nairobi', 'locale' => 'en-KE']);
        $user = $this->actingAsStaff(Role::Receptionist, ['name' => 'Asha Reception', 'email' => 'asha@example.com'], $hotel);
        $permissions = collect(Role::Receptionist->permissions())->map->value->sort()->values()->all();

        $this->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('app', ['name' => 'Hotel PMS', 'env' => 'testing'])
            ->where('auth.user', [
                'id' => $user->id,
                'name' => 'Asha Reception',
                'email' => 'asha@example.com',
                'roles' => [['value' => 'receptionist', 'label' => Role::Receptionist->label()]],
            ])
            ->where('auth.permissions', fn (Collection $values): bool => $values->sort()->values()->all() === $permissions)
            ->where('locale', 'en')
            ->where('hotel', [
                'name' => 'Kilimanjaro Lodge',
                'logo_url' => null,
                'currency' => 'USD',
                'timezone' => 'Africa/Nairobi',
                'locale' => 'en-KE',
            ])
            ->where('notifications', [])
            ->where('translations', fn (Collection $groups): bool => $groups->keys()->sort()->values()->all() === collect(Translations::FRONTEND_GROUPS)->sort()->values()->all()));
    }

    public function test_guest_pages_only_get_the_hotel_branding(): void
    {
        Hotel::factory()->create(['name' => 'Kilimanjaro Lodge']);

        $this->get('/admin/login')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('hotel', ['name' => 'Kilimanjaro Lodge', 'logo_url' => null])
            ->where('auth.user', null)
            ->where('auth.permissions', []));
    }

    public function test_translations_are_sent_once_until_they_change(): void
    {
        $this->actingAsStaff(Role::Admin);

        $page = $this->get('/admin')->assertOk()->viewData('page');
        $onceKey = 'translations.en.'.Translations::version('en');

        $this->assertSame(['prop' => 'translations', 'expiresAt' => null], $page['onceProps'][$onceKey]);
        $this->assertArrayHasKey('translations', $page['props']);

        $again = $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $page['version'],
            'X-Inertia-Except-Once-Props' => $onceKey,
        ])->get('/admin/profile');

        $again->assertOk();
        $this->assertSame('Profile/Show', $again->json('component'));
        $this->assertArrayNotHasKey('translations', $again->json('props'));
    }

    public function test_no_secret_reaches_the_browser(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);

        foreach (['/admin', '/admin/settings/hotel', '/admin/users', '/admin/profile'] as $url) {
            $response = $this->get($url)->assertOk();
            $html = $response->getContent();
            $json = (string) json_encode($response->viewData('page'), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            foreach ([config('services.channex.api_key'), config('services.channex.webhook_secret'), config('app.key'), $admin->password] as $secret) {
                $this->assertStringNotContainsString($secret, $html, $url);
                $this->assertStringNotContainsString($secret, $json, $url);
            }
        }
    }
}
