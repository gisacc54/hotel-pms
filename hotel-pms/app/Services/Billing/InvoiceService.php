<?php

namespace App\Services\Billing;

use App\Enums\InvoiceType;
use App\Enums\PaymentKind;
use App\Models\Booking;
use App\Models\Folio;
use App\Models\Hotel;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Bookings\BookingInventory;
use App\Support\Activity\ActivityLogger;
use App\Support\Hotel\CurrentHotel;
use App\Support\Hotel\HotelClock;
use App\Support\Intl;
use App\Support\Money\Money;

/**
 * Invoices and credit notes (FR-7.8, FR-7.9). An invoice is a numbered snapshot of one bill as it
 * stands: who it is billed to, the hotel's details and tax number, the lines (corrected lines and
 * their corrections, which cancel out, are left out), each tax, the payments and the balance. It
 * never changes afterwards. A bill has at most one invoice in force: to correct it, a credit note
 * cancels it (its own number, a reason) and a new invoice is issued, as fiscal systems require.
 */
final class InvoiceService
{
    public function __construct(
        private readonly BookingInventory $bookings,
        private readonly FolioStatements $statements,
        private readonly DocumentNumbering $numbering,
        private readonly ActivityLogger $activity,
        private readonly CurrentHotel $currentHotel,
        private readonly HotelClock $clock,
    ) {}

    public function issue(Folio $folio, User $actor): Invoice
    {
        return $this->bookings->locked($folio->booking, function (Booking $booking) use ($folio, $actor): Invoice {
            $folio = Folio::query()->findOrFail($folio->id);
            $open = $this->inForce($folio);

            if ($open !== null) {
                throw BillingRefused::because('invoice_in_force', ['number' => $open->number]);
            }

            $statement = $this->statements->forFolio($folio);
            $lines = $statement->standingLines();

            if ($lines === []) {
                throw BillingRefused::because('nothing_to_invoice');
            }

            $hotel = $this->currentHotel->hotel();
            $currency = $booking->currency;

            $invoice = $this->write($booking, $folio, [
                'type' => InvoiceType::Invoice,
                'number' => $this->numbering->next(DocumentNumbering::INVOICE),
                'bill_to' => $this->billTo($booking, $folio),
                'seller' => $this->seller($hotel),
                'lines' => array_map(fn (StatementLine $line): array => [
                    'date' => $line->date,
                    'until' => $line->until,
                    'description' => $line->description,
                    'quantity' => $line->quantity,
                    'unit_price' => $line->unitPrice->toDecimal(),
                    'amount' => $line->amount->toDecimal(),
                    'tax_added' => $line->taxAdded->toDecimal(),
                    'total' => $line->total()->toDecimal(),
                ], $lines),
                'taxes' => array_map(fn (array $tax): array => [...$tax, 'amount' => $tax['amount']->toDecimal()], $statement->taxSummary()),
                'payments' => $this->payments($booking, $statement),
                'net' => $statement->net()->toDecimal(),
                'tax_included' => $statement->taxIncluded()->toDecimal(),
                'tax_added' => $statement->taxAdded()->toDecimal(),
                'total' => $statement->total()->toDecimal(),
                'paid' => $statement->prepaid()->plus($statement->paid())->toDecimal(),
                'balance' => $statement->balance()->toDecimal(),
                'currency' => $currency,
            ], $actor);

            $this->activity->log('invoice.issued', $booking, properties: ['number' => $invoice->number, 'bill' => $folio->position, 'total' => (string) $invoice->total], actor: $actor);

            return $invoice;
        });
    }

    public function credit(Invoice $invoice, string $reason, User $actor): Invoice
    {
        return $this->bookings->locked($invoice->booking, function (Booking $booking) use ($invoice, $reason, $actor): Invoice {
            $invoice = Invoice::query()->with('folio')->findOrFail($invoice->id);

            if ($invoice->isCreditNote()) {
                throw BillingRefused::because('credit_credit_note');
            }

            if (Invoice::query()->where('credit_for_id', $invoice->id)->exists()) {
                throw BillingRefused::because('already_credited', ['number' => $invoice->number]);
            }

            $negate = fn (mixed $value): string => Money::zero($invoice->currency)->minus(Money::of((string) $value, $invoice->currency))->toDecimal();
            $total = $negate($invoice->total);

            $note = $this->write($booking, $invoice->folio, [
                'type' => InvoiceType::CreditNote,
                'number' => $this->numbering->next(DocumentNumbering::CREDIT_NOTE),
                'credit_for_id' => $invoice->id,
                'reason' => $reason,
                'bill_to' => $invoice->bill_to,
                'seller' => $this->seller($this->currentHotel->hotel()),
                'lines' => array_map(fn (array $line): array => [
                    ...$line,
                    'unit_price' => $negate($line['unit_price']),
                    'amount' => $negate($line['amount']),
                    'tax_added' => $negate($line['tax_added']),
                    'total' => $negate($line['total']),
                ], $invoice->lines),
                'taxes' => array_map(fn (array $tax): array => [...$tax, 'amount' => $negate($tax['amount'])], $invoice->taxes),
                'payments' => [],
                'net' => $negate($invoice->net),
                'tax_included' => $negate($invoice->tax_included),
                'tax_added' => $negate($invoice->tax_added),
                'total' => $total,
                'paid' => '0',
                'balance' => $total,
                'currency' => $invoice->currency,
            ], $actor);

            $this->activity->log('invoice.credited', $booking, properties: ['number' => $note->number, 'invoice' => $invoice->number, 'reason' => $reason], actor: $actor);

            return $note;
        });
    }

    /**
     * The bill's invoice that no credit note has cancelled, if any.
     */
    public function inForce(Folio $folio): ?Invoice
    {
        return Invoice::query()
            ->where('folio_id', $folio->id)
            ->where('type', InvoiceType::Invoice->value)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('invoices AS c')->whereColumn('c.credit_for_id', 'invoices.id'))
            ->latest('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function write(Booking $booking, Folio $folio, array $attributes, User $actor): Invoice
    {
        $invoice = new Invoice;
        $invoice->forceFill([
            ...$attributes,
            'booking_id' => $booking->id,
            'folio_id' => $folio->id,
            'business_date' => $this->clock->today()->toDateString(),
            'footer' => $this->currentHotel->hotel()->document_footer,
            'issued_by' => $actor->id,
        ])->save();

        return $invoice;
    }

    /**
     * Who the bill is for: the guest on the main bill unless it names someone; the named party
     * on other bills.
     *
     * @return array{name: string, company: bool, tax_number: string|null, address: string|null, email: string|null}
     */
    public function billTo(Booking $booking, Folio $folio): array
    {
        $guest = $booking->guest;

        if (filled($folio->bill_to_name)) {
            return [
                'name' => $folio->bill_to_name,
                'company' => $folio->bill_to_company,
                'tax_number' => $folio->bill_to_tax_number,
                'address' => $folio->bill_to_address,
                'email' => $folio->bill_to_email,
            ];
        }

        $country = $guest?->country_code ? (Intl::countries()[$guest->country_code] ?? $guest->country_code) : null;

        return [
            'name' => (string) $guest?->fullName(),
            'company' => false,
            'tax_number' => null,
            'address' => implode(', ', array_filter([$guest?->address, $guest?->city, $country])) ?: null,
            'email' => $folio->bill_to_email ?? $guest?->email,
        ];
    }

    /**
     * The hotel as the seller on its documents.
     *
     * @return array<string, string|null>
     */
    public function seller(Hotel $hotel): array
    {
        $country = $hotel->country_code ? (Intl::countries()[$hotel->country_code] ?? $hotel->country_code) : null;

        return [
            'name' => $hotel->name,
            'address' => implode(', ', array_filter([$hotel->address, $hotel->city, $hotel->state_region, $hotel->postal_code, $country])) ?: null,
            'phone' => $hotel->phone,
            'email' => $hotel->email,
            'website' => $hotel->website,
            'tax_number' => $hotel->tax_number,
            'logo_path' => $hotel->logo_path,
        ];
    }

    /**
     * Payments that stand (not reversed; reversals left out), and what the OTA collected.
     *
     * @return list<array<string, mixed>>
     */
    private function payments(Booking $booking, FolioStatement $statement): array
    {
        $reversed = $statement->reversedIds();
        $rows = [];

        if ($statement->prepaid()->isPositive()) {
            $rows[] = ['kind' => 'ota', 'date' => null, 'receipt_number' => null, 'method' => $booking->ota_name, 'currency' => $statement->currency, 'amount' => $statement->prepaid()->toDecimal(), 'hotel_amount' => $statement->prepaid()->toDecimal()];
        }

        foreach ($statement->payments as $payment) {
            if ($payment->kind === PaymentKind::Reversal || isset($reversed[$payment->id])) {
                continue;
            }

            $rows[] = [
                'kind' => $payment->kind->value,
                'date' => $payment->business_date->toDateString(),
                'receipt_number' => $payment->receipt_number,
                'method' => $payment->method_name,
                'currency' => $payment->currency,
                'amount' => (string) $payment->amount,
                'hotel_amount' => (string) $payment->hotel_amount,
            ];
        }

        return $rows;
    }
}
