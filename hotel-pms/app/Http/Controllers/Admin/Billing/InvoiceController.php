<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Billing\EmailDocumentRequest;
use App\Http\Requests\Admin\Billing\ReasonRequest;
use App\Models\Folio;
use App\Models\Invoice;
use App\Notifications\BillingDocumentMail;
use App\Services\Billing\BillingDocuments;
use App\Services\Billing\InvoiceService;
use App\Support\Activity\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

/**
 * Invoices and credit notes (FR-7.8, FR-7.9): issue, print, download as PDF, email, credit.
 */
class InvoiceController extends Controller
{
    public function store(Request $request, Folio $folio, InvoiceService $invoices): RedirectResponse
    {
        $invoice = $invoices->issue($folio, $request->user());

        return back(303)->with('success', __('flash.invoice_issued', ['number' => $invoice->number]));
    }

    public function show(Invoice $invoice, BillingDocuments $documents): View
    {
        return view('documents.invoice', $documents->invoiceData($invoice));
    }

    public function pdf(Invoice $invoice, BillingDocuments $documents): Response
    {
        return response($documents->invoicePdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.BillingDocuments::filename($invoice->number).'"',
        ]);
    }

    public function email(EmailDocumentRequest $request, Invoice $invoice, ActivityLogger $activity): RedirectResponse
    {
        $email = $request->validated('email');
        Notification::route('mail', $email)->notify(new BillingDocumentMail(BillingDocumentMail::INVOICE, $invoice->id, (int) $invoice->hotel_id));
        $activity->log('invoice.emailed', $invoice->booking, properties: ['number' => $invoice->number, 'email' => $email], actor: $request->user());

        return back(303)->with('success', __('flash.document_emailed', ['number' => $invoice->number, 'email' => $email]));
    }

    public function credit(ReasonRequest $request, Invoice $invoice, InvoiceService $invoices): RedirectResponse
    {
        $note = $invoices->credit($invoice, $request->validated('reason'), $request->user());

        return back(303)->with('success', __('flash.invoice_credited', ['number' => $invoice->number, 'note' => $note->number]));
    }
}
