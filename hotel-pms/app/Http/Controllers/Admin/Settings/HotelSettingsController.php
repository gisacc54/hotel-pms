<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Settings\UpdateHotelSettingsRequest;
use App\Services\HotelProfileService;
use App\Support\Hotel\CurrentHotel;
use App\Support\Intl;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Hotel profile and settings (FR-2.1, FR-1.6) and billing settings (FR-2.13, FR-2.14, FR-7.10).
 * Admin only (hotel_settings.manage).
 */
class HotelSettingsController extends Controller
{
    public function edit(CurrentHotel $currentHotel): Response
    {
        $hotel = $currentHotel->hotel();

        return Inertia::render('Settings/Hotel', [
            'settings' => [
                ...$hotel->only([
                    'name', 'email', 'phone', 'address', 'city', 'state_region', 'postal_code', 'country_code',
                    'website', 'timezone', 'currency', 'locale', 'check_in_time', 'check_out_time', 'tax_number',
                    'session_timeout_minutes', 'channex_property_id', 'second_currency', 'exchange_rate', 'invoice_number_format',
                    'receipt_number_format', 'credit_note_number_format', 'document_footer', 'discount_limit_percent',
                ]),
                'weekend_nights' => $hotel->weekendNights(),
                'logo_url' => $hotel->logoUrl(),
                'currency_locked' => $hotel->currencyIsLocked(),
                'profile_missing' => $hotel->missingProfileFields(),
            ],
            'options' => [
                'timezones' => Intl::timezones(),
                'currencies' => array_map(
                    fn (string $code): array => ['value' => $code, 'label' => $code.' — '.Intl::currencyName($code)],
                    config('pms.currencies'),
                ),
                'countries' => collect(Intl::countries())
                    ->map(fn (string $name, string $code): array => ['value' => $code, 'label' => $name])
                    ->values()
                    ->all(),
                'locales' => config('pms.format_locales'),
            ],
            'limits' => [
                'session_timeout_min' => (int) config('pms.session_timeout.min'),
                'session_timeout_max' => (int) config('session.lifetime'),
            ],
        ]);
    }

    public function update(UpdateHotelSettingsRequest $request, HotelProfileService $hotels): RedirectResponse
    {
        $hotels->update($request->validated());

        return redirect()->route('admin.settings.hotel.edit')->with('success', __('flash.hotel_settings_saved'));
    }
}
