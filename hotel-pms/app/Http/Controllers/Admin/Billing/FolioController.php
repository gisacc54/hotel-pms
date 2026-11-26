<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Billing\FolioRequest;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\Folio;
use App\Services\Billing\FolioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Split bills (FR-7.12): another bill for a company or a guest, who a bill is for, and which bill
 * a room's nights are charged to.
 */
class FolioController extends Controller
{
    public function store(FolioRequest $request, Booking $booking, FolioService $folios): RedirectResponse
    {
        $folio = $folios->add($booking, $request->validated(), $request->user());

        return back(303)->with('success', __('flash.bill_added', ['bill' => $folio->position, 'name' => $folio->bill_to_name]));
    }

    public function update(FolioRequest $request, Folio $folio, FolioService $folios): RedirectResponse
    {
        $folios->update($folio, $request->validated(), $request->user());

        return back(303)->with('success', __('flash.bill_updated', ['bill' => $folio->position]));
    }

    public function route(Request $request, BookingRoom $bookingRoom, FolioService $folios): RedirectResponse
    {
        $data = $request->validate(['folio_id' => ['nullable', 'integer', Rule::exists('folios', 'id')->where('booking_id', $bookingRoom->booking_id)]]);
        $folio = isset($data['folio_id']) ? Folio::query()->findOrFail((int) $data['folio_id']) : null;
        $folios->route($bookingRoom, $folio, $request->user());

        return back(303)->with('success', __('flash.room_routed', ['bill' => $folio?->position ?? 1]));
    }
}
