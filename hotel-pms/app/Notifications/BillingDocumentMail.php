<?php

namespace App\Notifications;

use App\Enums\PaymentKind;
use App\Models\Hotel;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Billing\BillingDocuments;
use App\Support\Hotel\CurrentHotel;
use App\Support\Money\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * An invoice, credit note or receipt emailed with its PDF attached (FR-7.8, FR-5.4). Queued and
 * sent after commit; holds ids, so the worker reads the document fresh for its hotel.
 */
class BillingDocumentMail extends Notification implements ShouldQueue
{
    use Queueable;

    public const INVOICE = 'invoice';

    public const RECEIPT = 'receipt';

    public function __construct(
        public readonly string $document,
        public readonly int $documentId,
        public readonly int $hotelId,
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return app(CurrentHotel::class)->run($this->hotelId, function (): MailMessage {
            $hotel = Hotel::query()->findOrFail($this->hotelId);
            $documents = app(BillingDocuments::class);

            if ($this->document === self::INVOICE) {
                $invoice = Invoice::query()->findOrFail($this->documentId);
                $key = $invoice->isCreditNote() ? 'credit_note' : 'invoice';

                return (new MailMessage)
                    ->subject(__("mail.billing.{$key}.subject", ['number' => $invoice->number, 'hotel' => $hotel->name]))
                    ->greeting(__('mail.billing.greeting', ['name' => $invoice->bill_to['name'] ?? '']))
                    ->line(__("mail.billing.{$key}.intro", ['number' => $invoice->number, 'amount' => Money::of($invoice->total, $invoice->currency)->format($hotel->locale)]))
                    ->line(__('mail.billing.attached'))
                    ->salutation(__('mail.billing.salutation', ['hotel' => $hotel->name]))
                    ->attachData($documents->invoicePdf($invoice), BillingDocuments::filename($invoice->number), ['mime' => 'application/pdf']);
            }

            $payment = Payment::query()->with('booking')->findOrFail($this->documentId);
            $key = $payment->kind === PaymentKind::Refund ? 'refund' : 'receipt';

            return (new MailMessage)
                ->subject(__("mail.billing.{$key}.subject", ['number' => $payment->receipt_number, 'hotel' => $hotel->name]))
                ->greeting(__('mail.billing.greeting', ['name' => $documents->receiptData($payment)['billTo']['name']]))
                ->line(__("mail.billing.{$key}.intro", [
                    'amount' => Money::of(ltrim((string) $payment->amount, '-'), $payment->currency)->format($hotel->locale),
                    'number' => $payment->booking->number,
                ]))
                ->line(__('mail.billing.attached'))
                ->salutation(__('mail.billing.salutation', ['hotel' => $hotel->name]))
                ->attachData($documents->receiptPdf($payment), BillingDocuments::filename((string) $payment->receipt_number), ['mime' => 'application/pdf']);
        });
    }
}
