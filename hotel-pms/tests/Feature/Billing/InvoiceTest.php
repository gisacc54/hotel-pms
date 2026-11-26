<?php

namespace Tests\Feature\Billing;

use App\Enums\Role;
use App\Models\Extra;
use App\Models\Folio;
use App\Models\Hotel;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tax;
use App\Notifications\BillingDocumentMail;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\MakesBills;
use Tests\TestCase;

/**
 * FR-7.8, FR-7.9, FR-7.15 (fiscal-ready): invoices are numbered snapshots of a bill that never
 * change; a bill has one invoice in force, corrected by a credit note; print, PDF and email.
 * Double at 118,000 a night incl. 18% VAT; 3 nights.
 */
class InvoiceTest extends TestCase
{
    use MakesBills;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpHotel();
        Hotel::query()->whereKey($this->hotel->id)->update(['tax_number' => '100-200-300', 'document_footer' => 'Thank you for staying with us.']);
        $this->forgetHotelContext();
        Tax::factory()->for($this->hotel)->percent('18')->create(['name' => 'VAT']);
    }

    private function mainBill(int $bookingId): Folio
    {
        return Folio::query()->where('booking_id', $bookingId)->where('position', 1)->sole();
    }

    public function test_an_invoice_is_a_numbered_snapshot_that_never_changes(): void
    {
        $booking = $this->stay();
        $this->pay($booking, '100000')->assertSessionHasNoErrors();
        $folio = $this->mainBill($booking->id);

        $this->post("/admin/folios/{$folio->id}/invoices")->assertSessionHasNoErrors()->assertSessionHas('success', 'Invoice INV-2026-00001 issued.');
        $this->post("/admin/folios/{$folio->id}/invoices")->assertSessionHas('error', 'Invoice INV-2026-00001 is still in force for this bill. Issue a credit note for it first.');

        $invoice = Invoice::query()->sole();
        $this->assertSame(['invoice', 'INV-2026-00001', '2026-12-01', '300000.00', '54000.00', '354000.00', '100000.00', '254000.00', 'Thank you for staying with us.'], [
            $invoice->type->value, $invoice->number, $invoice->business_date->toDateString(), $invoice->net, $invoice->tax_included, $invoice->total, $invoice->paid, $invoice->balance, $invoice->footer,
        ]);
        $this->assertSame(['Amina Juma', false, 'amina@example.com'], [$invoice->bill_to['name'], $invoice->bill_to['company'], $invoice->bill_to['email']]);
        $this->assertSame([$this->hotel->name, '100-200-300'], [$invoice->seller['name'], $invoice->seller['tax_number']]);
        $this->assertSame([['2026-12-01', '2026-12-03', 'Double · Room only', 3, '118000.00', '354000.00']], array_map(fn (array $line): array => [$line['date'], $line['until'], $line['description'], $line['quantity'], $line['unit_price'], $line['amount']], $invoice->lines));
        $this->assertSame('RCT-2026-00001', $invoice->payments[0]['receipt_number']);

        // Charges after the invoice change the bill, never the invoice.
        $extra = Extra::factory()->for($this->hotel)->create(['name' => 'Laundry', 'price' => '10000.00', 'pricing_mode' => 'per_stay']);
        $this->post("/admin/bookings/{$booking->id}/extras", ['extra_id' => $extra->id, 'quantity' => 1, 'service_date' => '2026-12-02'])->assertSessionHasNoErrors();
        $this->assertSame('354000.00', $invoice->fresh()->total);
        $this->get("/admin/bookings/{$booking->id}/bill")->assertInertia(fn (Assert $page) => $page
            ->where('bills.0.invoice_in_force', 'INV-2026-00001')
            ->where('bills.0.invoice_outdated', true));

        try {
            DB::transaction(fn () => DB::table('invoices')->where('id', $invoice->id)->update(['total' => '1.00']));
            $this->fail('The database changed an invoice.');
        } catch (QueryException) {
            $this->assertSame('354000.00', $invoice->fresh()->total);
        }
    }

    public function test_a_credit_note_cancels_an_invoice_so_a_new_one_can_be_issued(): void
    {
        $booking = $this->stay();
        $folio = $this->mainBill($booking->id);
        $this->post("/admin/folios/{$folio->id}/invoices")->assertSessionHasNoErrors();
        $invoice = Invoice::query()->sole();

        $this->actingAsStaff(Role::Receptionist, hotel: $this->hotel);
        $this->post("/admin/invoices/{$invoice->id}/credit", ['reason' => 'Wrong name'])->assertForbidden();

        $this->actingAsStaff(Role::Accountant, hotel: $this->hotel);
        $this->post("/admin/invoices/{$invoice->id}/credit", [])->assertSessionHasErrors('reason');
        $this->post("/admin/invoices/{$invoice->id}/credit", ['reason' => 'Billed to the wrong name'])->assertSessionHasNoErrors()->assertSessionHas('success', 'Invoice INV-2026-00001 credited by CN-2026-00001.');
        $this->post("/admin/invoices/{$invoice->id}/credit", ['reason' => 'Again'])->assertSessionHas('error', 'Invoice INV-2026-00001 has already been credited.');

        $note = Invoice::query()->where('type', 'credit_note')->sole();
        $this->assertSame([$invoice->id, 'Billed to the wrong name', '-354000.00', '-54000.00', '-354000.00'], [$note->credit_for_id, $note->reason, $note->total, $note->taxes[0]['amount'], $note->lines[0]['amount']]);
        $this->post("/admin/invoices/{$note->id}/credit", ['reason' => 'x'])->assertSessionHas('error', 'A credit note cannot be credited.');

        Hotel::query()->whereKey($this->hotel->id)->update(['invoice_number_format' => 'F/{n}']);
        $this->forgetHotelContext();
        $this->post("/admin/folios/{$folio->id}/invoices")->assertSessionHasNoErrors()->assertSessionHas('success', 'Invoice F/00001 issued.');
    }

    public function test_invoices_and_receipts_print_download_and_email_as_pdf(): void
    {
        Notification::fake();
        $booking = $this->stay();
        $this->pay($booking, '100000')->assertSessionHasNoErrors();
        $this->post("/admin/folios/{$this->mainBill($booking->id)->id}/invoices")->assertSessionHasNoErrors();
        $invoice = Invoice::query()->sole();
        $payment = Payment::query()->sole();

        $this->get("/admin/invoices/{$invoice->id}")->assertOk()->assertSee('INV-2026-00001')->assertSee('100-200-300')->assertSee('Thank you for staying with us.');
        $pdf = $this->get("/admin/invoices/{$invoice->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
        $this->get("/admin/payments/{$payment->id}/receipt")->assertOk()->assertSee('RCT-2026-00001')->assertSee('Amina Juma');
        $this->assertStringStartsWith('%PDF', (string) $this->get("/admin/payments/{$payment->id}/receipt/pdf")->assertOk()->getContent());

        $this->post("/admin/invoices/{$invoice->id}/email", ['email' => 'not-an-email'])->assertSessionHasErrors('email');
        $this->post("/admin/invoices/{$invoice->id}/email", ['email' => 'accounts@acme.example'])->assertSessionHasNoErrors();
        $this->post("/admin/payments/{$payment->id}/receipt/email", ['email' => 'amina@example.com'])->assertSessionHasNoErrors();

        Notification::assertSentOnDemand(BillingDocumentMail::class, fn (BillingDocumentMail $mail, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'accounts@acme.example' && $mail->document === 'invoice');
        $message = (new BillingDocumentMail('invoice', $invoice->id, $this->hotel->id))->toMail(new AnonymousNotifiable);
        $this->assertSame('Invoice INV-2026-00001 from '.$this->hotel->name, $message->subject);
        $this->assertSame('INV-2026-00001.pdf', $message->rawAttachments[0]['name']);
        $this->assertStringStartsWith('%PDF', $message->rawAttachments[0]['data']);

        $this->post("/admin/payments/{$payment->id}/reverse", ['reason' => 'Test'])->assertSessionHasNoErrors();
        $reversal = Payment::query()->where('kind', 'reversal')->sole();
        $this->get("/admin/payments/{$reversal->id}/receipt")->assertNotFound();
    }
}
