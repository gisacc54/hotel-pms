<?php

namespace App\Services\Billing;

use App\Enums\PaymentKind;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Hotel\CurrentHotel;
use App\Support\Money\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Closure;
use Illuminate\Support\Facades\Storage;

/**
 * Printable and PDF invoices, credit notes and receipts (FR-7.8, FR-5.4), and the end-of-day
 * report (FR-9.4). One Blade template per document serves the print page and the PDF; documents
 * show what was stored when they were issued, so a reprint matches the original.
 */
final class BillingDocuments
{
    public function __construct(
        private readonly CurrentHotel $currentHotel,
        private readonly InvoiceService $invoices,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function invoiceData(Invoice $invoice): array
    {
        $invoice->loadMissing(['booking.guest', 'creditFor', 'issuer:id,name']);

        return [
            'invoice' => $invoice,
            'seller' => $invoice->seller,
            'logo' => $this->logo($invoice->seller['logo_path'] ?? null),
            'money' => $this->money($invoice->currency),
            'title' => $invoice->type->label(),
        ];
    }

    public function invoicePdf(Invoice $invoice): string
    {
        return Pdf::loadView('documents.invoice', [...$this->invoiceData($invoice), 'pdf' => true])->setPaper('a4')->output();
    }

    /**
     * A receipt for a payment or a refund, with the bill it was paid on.
     *
     * @return array<string, mixed>
     */
    public function receiptData(Payment $payment): array
    {
        $payment->loadMissing(['booking.guest', 'folio', 'receiver:id,name', 'parent']);
        $hotel = $this->currentHotel->hotel();

        return [
            'payment' => $payment,
            'refund' => $payment->kind === PaymentKind::Refund,
            'billTo' => $this->invoices->billTo($payment->booking, $payment->folio),
            'seller' => $this->invoices->seller($hotel),
            'logo' => $this->logo($hotel->logo_path),
            'money' => fn (mixed $amount, ?string $currency = null): string => Money::of((string) $amount, $currency ?? $payment->currency)->format($hotel->locale),
            'mainCurrency' => $hotel->currency,
            'footer' => $hotel->document_footer,
        ];
    }

    public function receiptPdf(Payment $payment): string
    {
        return Pdf::loadView('documents.receipt', [...$this->receiptData($payment), 'pdf' => true])->setPaper('a5')->output();
    }

    /**
     * @param  array<string, mixed>  $report  EndOfDayReport::for()
     * @return array<string, mixed>
     */
    public function endOfDayData(array $report): array
    {
        $hotel = $this->currentHotel->hotel();

        return [
            'report' => $report,
            'seller' => $this->invoices->seller($hotel),
            'logo' => $this->logo($hotel->logo_path),
            'money' => fn (mixed $amount, ?string $currency = null): string => Money::of((string) $amount, $currency ?? $hotel->currency)->format($hotel->locale),
            'timezone' => $hotel->timezone,
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     */
    public function endOfDayPdf(array $report): string
    {
        return Pdf::loadView('documents.end-of-day', [...$this->endOfDayData($report), 'pdf' => true])->setPaper('a4')->output();
    }

    /**
     * A file name such as "INV-2026-00012.pdf" (characters unsafe in file names replaced).
     */
    public static function filename(string $number): string
    {
        return preg_replace('/[^A-Za-z0-9._-]+/', '-', $number).'.pdf';
    }

    /**
     * @return Closure(mixed): string
     */
    private function money(string $currency): Closure
    {
        $locale = $this->currentHotel->hotel()->locale;

        return fn (mixed $amount): string => Money::of((string) $amount, $currency)->format($locale);
    }

    /**
     * The logo inlined as a data URI, so the print page and the PDF need no file access.
     */
    private function logo(?string $path): ?string
    {
        if ($path === null || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        $mime = Storage::disk('public')->mimeType($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode((string) Storage::disk('public')->get($path));
    }
}
