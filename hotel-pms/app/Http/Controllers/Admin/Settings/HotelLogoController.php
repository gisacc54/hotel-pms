<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Settings\UploadHotelLogoRequest;
use App\Services\HotelProfileService;
use Illuminate\Http\RedirectResponse;

/**
 * Upload or remove the hotel logo (FR-2.1). Kept apart from the settings form so that form never
 * has to be sent as multipart data. Route middleware limits both actions to hotel_settings.manage.
 */
class HotelLogoController extends Controller
{
    public function store(UploadHotelLogoRequest $request, HotelProfileService $hotels): RedirectResponse
    {
        $hotels->replaceLogo($request->file('logo'));

        return redirect()->route('admin.settings.hotel.edit')->with('success', __('flash.hotel_logo_saved'));
    }

    public function destroy(HotelProfileService $hotels): RedirectResponse
    {
        $hotels->removeLogo();

        return redirect()->route('admin.settings.hotel.edit')->with('success', __('flash.hotel_logo_removed'));
    }
}
