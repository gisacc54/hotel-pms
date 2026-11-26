<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Enums\PaymentKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Billing\EmailDocumentRequest;
use App\Models\Payment;
use App\Notifications\BillingDocumentMail;
use App\Services\Billing\BillingDocuments;
use App\Support\Activity\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

/**
 * Receipts for payments and refunds (FR-7.8, FR-5.4): print, download as PDF, email. Reversals
 * have no receipt.
 */
class ReceiptController extends Controller
{
    public function show(Payment $payment, BillingDocuments $documents): View
    {
        $this->ensureReceipt($payment);

        return view('documents.receipt', $documents->receiptData($payment));
    }

    public function pdf(Payment $payment, BillingDocuments $documents): Response
    {
        $this->ensureReceipt($payment);

        return response($documents->receiptPdf($payment), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.BillingDocuments::filename((string) $payment->receipt_number).'"',
        ]);
    }

    public function email(EmailDocumentRequest $request, Payment $payment, ActivityLogger $activity): RedirectResponse
    {
        $this->ensureReceipt($payment);
        $email = $request->validated('email');
        Notification::route('mail', $email)->notify(new BillingDocumentMail(BillingDocumentMail::RECEIPT, $payment->id, (int) $payment->hotel_id));
        $activity->log('payment.receipt_emailed', $payment->booking, properties: ['number' => $payment->receipt_number, 'email' => $email], actor: $request->user());

        return back(303)->with('success', __('flash.document_emailed', ['number' => $payment->receipt_number, 'email' => $email]));
    }

    private function ensureReceipt(Payment $payment): void
    {
        abort_if($payment->kind === PaymentKind::Reversal, 404);
    }
}
