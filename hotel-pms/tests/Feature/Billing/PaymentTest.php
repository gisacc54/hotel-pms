<?php

namespace Tests\Feature\Billing;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Hotel;
use App\Models\Payment;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesBills;
use Tests\TestCase;

/**
 * FR-7.3, 7.4, 7.9, 7.11, 7.13: payments with gapless receipt numbers, deposits and part
 * payments, the second currency, refunds against a payment, reversals with a reason, roles, and
 * the append-only ledger. Double at 100,000 a night, no taxes; a 3-night stay owes 300,000.
 */
class PaymentTest extends TestCase
{
    use MakesBills;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpHotel('100000.00');
    }

    public function test_payments_get_receipt_numbers_and_move_the_payment_status(): void
    {
        $booking = $this->stay();

        $this->pay($booking, '100000', ['reference' => 'MPESA QX12'])->assertSessionHasNoErrors()->assertSessionHas('success', 'Payment recorded (receipt RCT-2026-00001).');

        $payment = Payment::query()->sole();
        $this->assertSame(
            ['payment', 'RCT-2026-00001', 'TZS', '100000.00', '1.000000', '100000.00', 'MPESA QX12', true, 'Cash', 'cash', '2026-12-01', $this->staff->id],
            [$payment->kind->value, $payment->receipt_number, $payment->currency, $payment->amount, $payment->exchange_rate, $payment->hotel_amount, $payment->reference, $payment->is_deposit, $payment->method_name, $payment->method_type->value, $payment->business_date->toDateString(), $payment->received_by],
        );
        $this->assertSame('deposit_paid', $booking->fresh()->payment_status->value);
        $this->assertSame('200000.00', $this->bills($booking)[0]['totals']['balance']);
        $this->assertEquals(['bill' => 1, 'receipt' => 'RCT-2026-00001', 'method' => 'Cash', 'amount' => '100000.00', 'currency' => 'TZS', 'hotel_amount' => '100000.00'], ActivityLog::query()->where('event', 'payment.recorded')->sole()->properties);

        $this->pay($booking, '200000')->assertSessionHasNoErrors();
        $this->assertSame('RCT-2026-00002', Payment::query()->latest('id')->value('receipt_number'));
        $this->assertSame('paid', $booking->fresh()->payment_status->value);
        $this->assertSame('0.00', $this->bills($booking)[0]['totals']['balance']);
    }

    public function test_payments_in_the_second_currency_use_the_hotel_rate_of_the_moment(): void
    {
        Hotel::query()->whereKey($this->hotel->id)->update(['second_currency' => 'USD', 'exchange_rate' => '2650.000000']);
        $this->forgetHotelContext();
        $booking = $this->stay();

        $this->pay($booking, '100', ['currency' => 'usd'])->assertSessionHasNoErrors();
        $this->pay($booking, '10', ['currency' => 'EUR'])->assertSessionHasErrors('currency');
        $this->pay($booking, '10.555', ['currency' => 'USD'])->assertSessionHasErrors('amount');

        $payment = Payment::query()->sole();
        $this->assertSame(['USD', '100.00', '2650.000000', '265000.00'], [$payment->currency, $payment->amount, $payment->exchange_rate, $payment->hotel_amount]);
        $this->assertSame('35000.00', $this->bills($booking)[0]['totals']['balance']);

        Hotel::query()->whereKey($this->hotel->id)->update(['exchange_rate' => '2700.000000']);
        $this->forgetHotelContext();
        $this->assertSame('35000.00', $this->bills($booking)[0]['totals']['balance']);
    }

    public function test_refunds_are_limited_to_what_is_left_of_the_payment(): void
    {
        $booking = $this->stay();
        $this->pay($booking, '300000')->assertSessionHasNoErrors();
        $payment = Payment::query()->sole();

        $this->post("/admin/payments/{$payment->id}/refund", ['amount' => '50000'])->assertSessionHasErrors('reason');
        $this->post("/admin/payments/{$payment->id}/refund", ['amount' => '50000', 'reason' => 'Left a day early'])->assertSessionHasNoErrors()->assertSessionHas('success', 'Refund recorded (receipt RCT-2026-00002).');
        $this->post("/admin/payments/{$payment->id}/refund", ['amount' => '260000', 'reason' => 'Too much'])->assertSessionHasErrors(['amount' => 'At most 250,000.00 TZS can still be refunded on this payment.']);

        $refund = Payment::query()->where('kind', 'refund')->sole();
        $this->assertSame(['-50000.00', '-50000.00', $payment->id, 'Left a day early', 'RCT-2026-00002'], [$refund->amount, $refund->hotel_amount, $refund->parent_id, $refund->reason, $refund->receipt_number]);
        $this->assertSame('50000.00', $this->bills($booking)[0]['totals']['balance']);
        $this->assertSame('deposit_paid', $booking->fresh()->payment_status->value);

        $this->post("/admin/payments/{$refund->id}/refund", ['amount' => '1', 'reason' => 'x'])->assertSessionHas('error', 'Only a payment can be refunded.');
        $this->post("/admin/payments/{$payment->id}/refund", ['amount' => '250000', 'reason' => 'Booking cancelled'])->assertSessionHasNoErrors();
        $this->assertSame('refunded', $booking->fresh()->payment_status->value);
    }

    public function test_a_reversal_cancels_a_payment_or_refund_with_a_reason(): void
    {
        $booking = $this->stay();
        $this->pay($booking, '100000')->assertSessionHasNoErrors();
        $payment = Payment::query()->sole();
        $this->post("/admin/payments/{$payment->id}/refund", ['amount' => '20000', 'reason' => 'Overcharged'])->assertSessionHasNoErrors();
        $refund = Payment::query()->where('kind', 'refund')->sole();

        $this->post("/admin/payments/{$payment->id}/reverse", [])->assertSessionHasErrors('reason');
        $this->post("/admin/payments/{$payment->id}/reverse", ['reason' => 'Wrong booking'])->assertSessionHas('error', 'This payment has refunds: reverse them first.');
        $this->post("/admin/payments/{$refund->id}/reverse", ['reason' => 'Refund not made'])->assertSessionHasNoErrors();
        $this->post("/admin/payments/{$payment->id}/reverse", ['reason' => 'Wrong booking'])->assertSessionHasNoErrors()->assertSessionHas('success', 'Payment RCT-2026-00001 reversed.');
        $this->post("/admin/payments/{$payment->id}/reverse", ['reason' => 'Again'])->assertSessionHas('error', 'This has already been reversed.');

        $reversal = Payment::query()->where('kind', 'reversal')->where('parent_id', $payment->id)->sole();
        $this->assertSame(['-100000.00', '-100000.00', null, 'Wrong booking'], [$reversal->amount, $reversal->hotel_amount, $reversal->receipt_number, $reversal->reason]);
        $this->assertSame('300000.00', $this->bills($booking)[0]['totals']['balance']);
        $this->assertSame('unpaid', $booking->fresh()->payment_status->value);
        $this->assertSame(4, Payment::query()->count());
    }

    public function test_each_role_may_do_only_its_part(): void
    {
        $booking = $this->stay();
        $this->pay($booking, '100000')->assertSessionHasNoErrors();
        $payment = Payment::query()->sole();

        $this->actingAsStaff(Role::Receptionist, hotel: $this->hotel);
        $this->pay($booking, '1000')->assertSessionHasNoErrors();
        $this->post("/admin/payments/{$payment->id}/refund", ['amount' => '1000', 'reason' => 'x'])->assertForbidden();
        $this->post("/admin/payments/{$payment->id}/reverse", ['reason' => 'x'])->assertForbidden();

        $this->actingAsStaff(Role::Housekeeping, hotel: $this->hotel);
        $this->pay($booking, '1000')->assertForbidden();
        $this->get("/admin/bookings/{$booking->id}/bill")->assertForbidden();

        $this->actingAsStaff(Role::Accountant, hotel: $this->hotel);
        $this->post("/admin/payments/{$payment->id}/refund", ['amount' => '1000', 'reason' => 'Goodwill'])->assertSessionHasNoErrors();

        $foreign = $this->inAnotherHotel(fn (Hotel $hotel) => $hotel);
        $this->actingAsStaff(Role::Admin, hotel: $foreign);
        $this->post("/admin/payments/{$payment->id}/reverse", ['reason' => 'x'])->assertNotFound();
    }

    public function test_the_ledger_is_append_only(): void
    {
        $booking = $this->stay();
        $this->pay($booking, '100000')->assertSessionHasNoErrors();
        $id = Payment::query()->value('id');

        foreach ([fn () => DB::table('payments')->where('id', $id)->update(['amount' => '1.00']), fn () => DB::table('payments')->where('id', $id)->delete()] as $change) {
            try {
                DB::transaction($change);
                $this->fail('The database changed a payment.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame('100000.00', Payment::query()->value('amount'));
    }
}
