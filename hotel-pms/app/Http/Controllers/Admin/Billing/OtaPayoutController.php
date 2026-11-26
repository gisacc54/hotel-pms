<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Billing\OtaPayoutRequest;
use App\Http\Requests\Admin\Billing\ReasonRequest;
use App\Models\Booking;
use App\Models\OtaPayout;
use App\Services\Billing\OtaPayoutService;
use Illuminate\Http\RedirectResponse;

/**
 * Payouts from OTAs for bookings they collected (FR-7.14).
 */
class OtaPayoutController extends Controller
{
    public function store(OtaPayoutRequest $request, Booking $booking, OtaPayoutService $payouts): RedirectResponse
    {
        $data = $request->validated();
        $payouts->record($booking, $data['amount'], $data['received_on'], $data['reference'] ?? null, $request->user());

        return back(303)->with('success', __('flash.payout_recorded', ['number' => $booking->number]));
    }

    public function reverse(ReasonRequest $request, OtaPayout $payout, OtaPayoutService $payouts): RedirectResponse
    {
        $payouts->reverse($payout, $request->validated('reason'), $request->user());

        return back(303)->with('success', __('flash.payout_reversed'));
    }
}
