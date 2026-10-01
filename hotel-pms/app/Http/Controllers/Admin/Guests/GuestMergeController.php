<?php

namespace App\Http\Controllers\Admin\Guests;

use App\Http\Controllers\Controller;
use App\Models\Guest;
use App\Services\Guests\GuestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Merge a duplicate profile into this one (FR-6.4). Admin and Manager (guests.merge).
 */
class GuestMergeController extends Controller
{
    public function store(Request $request, Guest $guest, GuestService $guests): RedirectResponse
    {
        $validated = $request->validate([
            'duplicate_id' => ['required', 'integer', Rule::exists('guests', 'id')->where('hotel_id', $guest->hotel_id)->whereNull('merged_into_guest_id')],
        ]);

        $duplicate = Guest::query()->findOrFail((int) $validated['duplicate_id']);
        $guests->merge($duplicate, $guest, $request->user());

        return back(303)->with('success', __('flash.guest_merged', ['name' => $duplicate->fullName(), 'into' => $guest->fullName()]));
    }
}
