<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Billing\ReasonRequest;
use App\Http\Requests\Admin\Billing\RefundPaymentRequest;
use App\Http\Requests\Admin\Billing\StorePaymentRequest;
use App\Models\Booking;
use App\Models\Folio;
use App\Models\Payment;
use App\Services\Billing\PaymentService;
use Illuminate\Http\RedirectResponse;

/**
 * Payments (FR-7.3, FR-7.4), refunds (FR-7.11) and reversals (FR-7.9) on a booking's bills.
 */
class PaymentController extends Controller
{
    public function store(StorePaymentRequest $request, Booking $booking, PaymentService $payments): RedirectResponse
    {
        $payment = $payments->record(Folio::of($booking, $request->validated('folio_id')), $request->validated(), $request->user());

        return back(303)->with('success', __('flash.payment_recorded', ['number' => $payment->receipt_number]));
    }

    public function refund(RefundPaymentRequest $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $refund = $payments->refund($payment, $request->validated('amount'), $request->validated('reason'), $request->user());

        return back(303)->with('success', __('flash.payment_refunded', ['number' => $refund->receipt_number]));
    }

    public function reverse(ReasonRequest $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $payments->reverse($payment, $request->validated('reason'), $request->user());

        return back(303)->with('success', __('flash.payment_reversed', ['number' => $payment->receipt_number]));
    }
}
