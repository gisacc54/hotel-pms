<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Billing\GiveDiscountRequest;
use App\Http\Requests\Admin\Billing\PostExtraRequest;
use App\Http\Requests\Admin\Billing\ReasonRequest;
use App\Models\Booking;
use App\Models\Extra;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Services\Billing\ChargeService;
use App\Support\Hotel\HotelClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Extras (FR-7.2) and discounts (FR-7.10) on a booking's bills, their corrections (FR-7.9) and
 * moving them between bills (FR-7.12).
 */
class ChargeController extends Controller
{
    public function extra(PostExtraRequest $request, Booking $booking, ChargeService $charges): RedirectResponse
    {
        $data = $request->validated();
        $extra = Extra::query()->findOrFail((int) $data['extra_id']);
        $charges->postExtra(Folio::of($booking, $data['folio_id'] ?? null), $extra, (int) $data['quantity'], $data['unit_price'] ?? null, $data['service_date'], $request->user());

        return back(303)->with('success', __('flash.extra_posted', ['name' => $extra->name]));
    }

    public function discount(GiveDiscountRequest $request, Booking $booking, ChargeService $charges, HotelClock $clock): RedirectResponse
    {
        $data = $request->validated();
        $charges->giveDiscount(Folio::of($booking, $data['folio_id'] ?? null), $data['mode'], (string) $data['value'], $data['reason'], $clock->today()->toDateString(), $request->user());

        return back(303)->with('success', __('flash.discount_given'));
    }

    public function reverse(ReasonRequest $request, FolioLine $line, ChargeService $charges): RedirectResponse
    {
        $charges->reverse($line, $request->validated('reason'), $request->user());

        return back(303)->with('success', __('flash.charge_reversed', ['name' => $line->description]));
    }

    public function move(Request $request, FolioLine $line, ChargeService $charges): RedirectResponse
    {
        $data = $request->validate(['folio_id' => ['required', 'integer', Rule::exists('folios', 'id')->where('booking_id', $line->booking_id)]]);
        $target = Folio::query()->findOrFail((int) $data['folio_id']);
        $charges->move($line, $target, $request->user());

        return back(303)->with('success', __('flash.charge_moved', ['name' => $line->description, 'bill' => $target->position]));
    }
}
