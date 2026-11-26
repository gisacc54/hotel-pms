<?php

namespace Tests\Feature\Billing;

use App\Enums\Role;
use App\Models\Booking;
use App\Models\Extra;
use App\Models\Folio;
use App\Models\Invoice;
use App\Models\OtaPayout;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\MakesBills;
use Tests\TestCase;

/**
 * PRD §10 acceptance and FR-7.5–7.7, FR-7.14: a booking Booking.com collected shows "Prepaid via
 * OTA" with nothing to pay for the room; extras are a separate balance; a VCC payment is recorded
 * as such; the payout (room charges less commission) is tracked until it reaches the bank.
 * Double at 100,000 a night, no taxes; 3 nights.
 */
class OtaBillingTest extends TestCase
{
    use MakesBills;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpHotel('100000.00');
    }

    private function otaBooking(): Booking
    {
        $booking = $this->stay();

        // Until the Channex module (M5) imports OTA bookings, turn a booking into one directly.
        return $this->inHotel($this->hotel, function () use ($booking): Booking {
            $booking->forceFill([
                'source' => 'ota', 'payment_collect' => 'ota', 'ota_name' => 'Booking.com', 'ota_reservation_code' => '4207531', 'ota_commission' => '45000.00',
            ])->save();

            return $booking;
        });
    }

    public function test_a_prepaid_ota_booking_owes_only_its_extras(): void
    {
        $booking = $this->otaBooking();
        $this->assertSame('prepaid_via_ota', $booking->fresh()->payment_status->value);
        $this->assertSame(['300000.00', '300000.00', '0.00'], array_values(array_intersect_key($this->bills($booking)[0]['totals'], array_flip(['total', 'prepaid', 'balance']))));

        $laundry = Extra::factory()->for($this->hotel)->create(['name' => 'Laundry', 'price' => '20000.00', 'pricing_mode' => 'per_stay']);
        $this->post("/admin/bookings/{$booking->id}/extras", ['extra_id' => $laundry->id, 'quantity' => 1, 'service_date' => '2026-12-02'])->assertSessionHasNoErrors();
        $this->assertSame('20000.00', $this->bills($booking)[0]['totals']['balance']);
        $this->assertSame('prepaid_via_ota', $booking->fresh()->payment_status->value);

        $this->pay($booking, '20000', ['is_vcc' => true])->assertSessionHasNoErrors();
        $this->assertTrue(Payment::query()->sole()->is_vcc);
        $this->get("/admin/bookings/{$booking->id}/bill")->assertInertia(fn (Assert $page) => $page->where('booking.vcc_charged', true)->where('totals.balance', '0.00'));

        $direct = $this->stay('2026-12-10', '2026-12-11');
        $this->pay($direct, '1000', ['is_vcc' => true])->assertSessionHasErrors('is_vcc');

        $this->post('/admin/folios/'.Folio::of($booking)->id.'/invoices')->assertSessionHasNoErrors();
        $this->assertSame([['ota', 'Booking.com', '300000.00'], ['payment', 'Cash', '20000.00']], array_map(fn (array $row): array => [$row['kind'], $row['method'], $row['hotel_amount']], Invoice::query()->sole()->payments));
    }

    public function test_the_ota_payout_is_tracked_until_it_reaches_the_bank(): void
    {
        $booking = $this->otaBooking();

        $this->get("/admin/bookings/{$booking->id}/bill")->assertInertia(fn (Assert $page) => $page
            ->where('payout.expected', '255000.00')->where('payout.commission', '45000.00')->where('payout.outstanding', '255000.00'));
        $this->get('/admin/reports/ota-payouts')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Reports/OtaPayouts')
            ->where('rows.0.number', $booking->number)
            ->where('rows.0.outstanding', '255000.00')
            ->where('totals.outstanding', '255000.00'));

        $this->post("/admin/bookings/{$booking->id}/ota-payouts", ['amount' => '255000', 'received_on' => '2026-12-02'])->assertSessionHasErrors('received_on');
        $this->post("/admin/bookings/{$booking->id}/ota-payouts", ['amount' => '255000', 'received_on' => '2026-12-01', 'reference' => 'BDC payout 88'])->assertSessionHasNoErrors();

        $this->get('/admin/reports/ota-payouts')->assertInertia(fn (Assert $page) => $page->where('rows', []));
        $this->get('/admin/reports/ota-payouts?show=all')->assertInertia(fn (Assert $page) => $page->where('rows.0.received', '255000.00')->where('rows.0.outstanding', '0.00'));

        $this->actingAsStaff(Role::Accountant, hotel: $this->hotel);
        $payout = OtaPayout::query()->sole();
        $this->post("/admin/ota-payouts/{$payout->id}/reverse", ['reason' => 'Payout was for another booking'])->assertSessionHasNoErrors();
        $this->post("/admin/ota-payouts/{$payout->id}/reverse", ['reason' => 'Again'])->assertSessionHas('error', 'This has already been reversed.');
        $this->get("/admin/bookings/{$booking->id}/bill")->assertInertia(fn (Assert $page) => $page->where('payout.outstanding', '255000.00'));

        $direct = $this->stay('2026-12-10', '2026-12-11');
        $this->post("/admin/bookings/{$direct->id}/ota-payouts", ['amount' => '1000', 'received_on' => '2026-12-01'])->assertSessionHas('error', 'Payouts are recorded only for bookings the OTA collected.');

        $this->actingAsStaff(Role::Receptionist, hotel: $this->hotel);
        $this->get('/admin/reports/ota-payouts')->assertForbidden();
    }
}
