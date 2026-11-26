<?php

namespace Tests\Feature\Hotel;

use App\Enums\Role;
use App\Events\RatesChanged;
use App\Models\ActivityLog;
use App\Models\RatePlan;
use App\Models\RoomType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * FR-2.1 hotel profile and FR-1.6 session timeout, Admin only.
 */
class HotelSettingsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return [
            'name' => 'Kilimanjaro View Lodge',
            'email' => 'stay@example.com',
            'phone' => '+255 700 111 222',
            'website' => 'https://example.com',
            'tax_number' => '123-456-789',
            'address' => 'Plot 12, Sokoine Road',
            'city' => 'Arusha',
            'state_region' => 'Arusha',
            'postal_code' => '23101',
            'country_code' => 'tz',
            'timezone' => 'Africa/Dar_es_Salaam',
            'currency' => 'usd',
            'locale' => 'en-TZ',
            'check_in_time' => '14:00',
            'check_out_time' => '10:30',
            'session_timeout_minutes' => 20,
            ...$overrides,
        ];
    }

    public function test_admin_sees_the_settings_page(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);

        $this->get('/admin/settings/hotel')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Settings/Hotel')
            ->where('settings.name', $admin->hotel->name)
            ->where('settings.check_in_time', '14:00')
            ->where('settings.currency_locked', false)
            ->has('options.timezones')
            ->has('options.currencies')
            ->has('options.countries')
            ->where('limits.session_timeout_max', 480));
    }

    public function test_the_form_and_the_setup_checklist_name_the_same_missing_profile_fields(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);
        $admin->hotel->forceFill(['address' => 'Plot 12, Sokoine Road', 'phone' => '+255 700 111 222', 'email' => null])->save();

        $this->get('/admin/settings/hotel')->assertInertia(fn (Assert $page) => $page->where('settings.profile_missing', ['email']));
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('setup.hotel_profile_complete', false));

        $this->put('/admin/settings/hotel', $this->validPayload())->assertSessionHasNoErrors();

        $this->get('/admin/settings/hotel')->assertInertia(fn (Assert $page) => $page->where('settings.profile_missing', []));
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('setup.hotel_profile_complete', true));
    }

    public function test_a_valid_update_is_saved_logged_and_shared(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);

        $this->put('/admin/settings/hotel', $this->validPayload())
            ->assertRedirect('/admin/settings/hotel')
            ->assertSessionHas('success', __('flash.hotel_settings_saved'));

        $hotel = $admin->hotel->fresh();
        $this->assertSame('Kilimanjaro View Lodge', $hotel->name);
        $this->assertSame('TZ', $hotel->country_code);
        $this->assertSame('USD', $hotel->currency);
        $this->assertSame('10:30', $hotel->check_out_time);
        $this->assertSame(20, $hotel->session_timeout_minutes);

        $log = ActivityLog::query()->where('event', 'hotel.updated')->latest('id')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('10:30', $log->new_values['check_out_time']);
        $this->assertSame('11:00', $log->old_values['check_out_time']);

        $this->forgetHotelContext();
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('hotel.name', 'Kilimanjaro View Lodge')->where('hotel.currency', 'USD'));
    }

    public function test_billing_settings_are_saved_and_validated(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);
        $billing = [
            'second_currency' => 'usd', 'exchange_rate' => '2650.5', 'invoice_number_format' => 'INV/{year}/{n}', 'receipt_number_format' => 'R-{n}',
            'credit_note_number_format' => 'CN-{year}-{n}', 'document_footer' => 'Bank: CRDB 0150', 'discount_limit_percent' => '12.5',
        ];

        $this->put('/admin/settings/hotel', $this->validPayload(['currency' => 'tzs', ...$billing]))->assertSessionHasNoErrors();
        $hotel = $admin->hotel->fresh();
        $this->assertSame(['USD', '2650.500000', 'INV/{year}/{n}', 'R-{n}', 'CN-{year}-{n}', 'Bank: CRDB 0150', '12.50'], [
            $hotel->second_currency, $hotel->exchange_rate, $hotel->invoice_number_format, $hotel->receipt_number_format,
            $hotel->credit_note_number_format, $hotel->document_footer, $hotel->discount_limit_percent,
        ]);

        // Fields a client leaves out keep their values; removing the second currency drops its rate.
        $this->put('/admin/settings/hotel', $this->validPayload(['currency' => 'tzs']))->assertSessionHasNoErrors();
        $this->assertSame('USD', $admin->hotel->fresh()->second_currency);
        $this->put('/admin/settings/hotel', $this->validPayload(['currency' => 'tzs', 'second_currency' => '', 'exchange_rate' => '2650']))->assertSessionHasNoErrors();
        $this->assertSame([null, null], [$admin->hotel->fresh()->second_currency, $admin->hotel->fresh()->exchange_rate]);

        $cases = [
            'invoice_number_format' => ['invoice_number_format' => 'INV-{year}'],
            'credit_note_number_format' => ['credit_note_number_format' => 'CN-{n}-{n}'],
            'receipt_number_format' => ['receipt_number_format' => 'R#{n}'],
            'second_currency' => ['second_currency' => 'TZS', 'exchange_rate' => '1'],
            'exchange_rate' => ['second_currency' => 'USD'],
            'discount_limit_percent' => ['discount_limit_percent' => '101'],
        ];

        foreach ($cases as $field => $values) {
            $this->from('/admin/settings/hotel')->put('/admin/settings/hotel', $this->validPayload(['currency' => 'tzs', ...$values]))->assertSessionHasErrors($field);
        }

        $this->put('/admin/settings/hotel', $this->validPayload(['currency' => 'tzs', 'second_currency' => 'USD', 'exchange_rate' => '0']))->assertSessionHasErrors('exchange_rate');
        $this->put('/admin/settings/hotel', $this->validPayload(['currency' => 'tzs', 'invoice_number_format' => 'X-{n}', 'receipt_number_format' => 'X-{n}']))->assertSessionHasErrors('receipt_number_format');

        $this->get('/admin/settings/hotel')->assertInertia(fn (Assert $page) => $page->where('settings.invoice_number_format', 'INV/{year}/{n}')->where('settings.discount_limit_percent', '12.50'));
    }

    public function test_saving_without_changes_logs_nothing(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);
        $hotel = $admin->hotel;
        $payload = [
            ...$hotel->only(['name', 'email', 'phone', 'website', 'tax_number', 'address', 'city', 'state_region', 'postal_code', 'country_code', 'timezone', 'currency', 'locale', 'check_in_time', 'check_out_time', 'session_timeout_minutes']),
        ];

        $before = ActivityLog::query()->where('event', 'hotel.updated')->count();
        $this->put('/admin/settings/hotel', $payload)->assertRedirect();

        $this->assertSame($before, ActivityLog::query()->where('event', 'hotel.updated')->count());
    }

    public function test_invalid_values_are_rejected(): void
    {
        $this->actingAsStaff(Role::Admin);

        $cases = [
            'timezone' => 'Mars/Olympus',
            'currency' => 'XYZ',
            'check_in_time' => '25:00',
            'country_code' => 'XX',
            'email' => 'not-an-email',
            'locale' => 'fr-FR',
        ];

        foreach ($cases as $field => $value) {
            $this->from('/admin/settings/hotel')->put('/admin/settings/hotel', $this->validPayload([$field => $value]))
                ->assertSessionHasErrors($field);
        }

        foreach ([4, 481] as $minutes) {
            $this->from('/admin/settings/hotel')->put('/admin/settings/hotel', $this->validPayload(['session_timeout_minutes' => $minutes]))
                ->assertSessionHasErrors('session_timeout_minutes');
        }
    }

    public function test_the_currency_is_locked_once_connected_to_channex_but_other_fields_save(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);
        $admin->hotel->forceFill(['channex_property_id' => '716305c4-561a-4561-a187-7f5b8aeb5920', 'currency' => 'TZS'])->save();
        $this->forgetHotelContext();

        $this->from('/admin/settings/hotel')->put('/admin/settings/hotel', $this->validPayload(['currency' => 'USD']))
            ->assertSessionHasErrors(['currency' => __('hotel.errors.currency_locked')]);

        $this->put('/admin/settings/hotel', $this->validPayload(['currency' => 'TZS', 'name' => 'Renamed']))->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $admin->hotel->fresh()->name);
    }

    public function test_the_logo_can_be_uploaded_replaced_and_removed(): void
    {
        Storage::fake('public');
        $admin = $this->actingAsStaff(Role::Admin);

        $this->post('/admin/settings/hotel/logo', ['logo' => UploadedFile::fake()->image('logo.png', 200, 200)])
            ->assertRedirect('/admin/settings/hotel');
        $first = $admin->hotel->fresh()->logo_path;
        Storage::disk('public')->assertExists($first);

        $this->forgetHotelContext();
        $this->post('/admin/settings/hotel/logo', ['logo' => UploadedFile::fake()->image('logo.webp', 200, 200)]);
        $second = $admin->hotel->fresh()->logo_path;
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);

        $this->forgetHotelContext();
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('hotel.logo_url', '/storage/'.$second));

        $this->delete('/admin/settings/hotel/logo')->assertRedirect('/admin/settings/hotel');
        $this->assertNull($admin->hotel->fresh()->logo_path);
        Storage::disk('public')->assertMissing($second);
    }

    public function test_unsafe_or_oversized_logos_are_rejected(): void
    {
        Storage::fake('public');
        $this->actingAsStaff(Role::Admin);

        $files = [
            UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->image('big.png')->size(3000),
            UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'),
        ];

        foreach ($files as $file) {
            $this->from('/admin/settings/hotel')->post('/admin/settings/hotel/logo', ['logo' => $file])->assertSessionHasErrors('logo');
        }
    }

    public function test_weekend_nights_are_saved_sorted_and_reprice_every_plan(): void
    {
        Event::fake([RatesChanged::class]);
        $admin = $this->actingAsStaff(Role::Admin);
        $plan = RatePlan::factory()->for(RoomType::factory()->for($admin->hotel))->create();

        $this->put('/admin/settings/hotel', $this->validPayload(['currency' => 'TZS', 'weekend_nights' => ['6', '5', '7']]))->assertSessionHasNoErrors();

        $this->assertSame([5, 6, 7], $admin->hotel->fresh()->weekendNights());
        Event::assertDispatched(RatesChanged::class, fn (RatesChanged $event): bool => $event->ratePlanIds === [$plan->id] && $event->reason === 'weekend_nights');

        $this->from('/admin/settings/hotel')->put('/admin/settings/hotel', $this->validPayload(['currency' => 'TZS', 'weekend_nights' => [8]]))->assertSessionHasErrors('weekend_nights.0');
        $this->from('/admin/settings/hotel')->put('/admin/settings/hotel', $this->validPayload(['currency' => 'TZS', 'weekend_nights' => [5, 5]]))->assertSessionHasErrors('weekend_nights.0');
    }

    public function test_a_manager_cannot_change_hotel_settings(): void
    {
        $this->actingAsStaff(Role::Manager);

        $this->get('/admin/settings/hotel')->assertForbidden();
        $this->put('/admin/settings/hotel', $this->validPayload())->assertForbidden();
    }
}
