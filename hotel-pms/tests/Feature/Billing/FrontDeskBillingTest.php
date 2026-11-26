<?php

namespace Tests\Feature\Billing;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\Payment;
use App\Models\Room;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\MakesBills;
use Tests\TestCase;

/**
 * FR-5.1 unpaid balances on the dashboard, FR-5.2 a deposit at check-in, FR-5.4/5.5 check-out with
 * the bill: a balance blocks it unless a manager confirms. Double at 100,000 a night, no taxes.
 */
class FrontDeskBillingTest extends TestCase
{
    use MakesBills;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpHotel('100000.00', Role::Receptionist);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function checkIn(Booking $booking, array $extra = []): void
    {
        $this->post("/admin/bookings/{$booking->id}/check-in", [
            'guest' => ['first_name' => 'Amina', 'last_name' => 'Juma'],
            'document' => ['type' => 'passport', 'number' => 'TZ123456', 'verified' => true],
            'rooms' => [BookingRoom::query()->where('booking_id', $booking->id)->value('id') => Room::query()->where('number', '101')->value('id')],
            ...$extra,
        ])->assertSessionHasNoErrors();
    }

    public function test_a_deposit_is_taken_at_check_in(): void
    {
        $booking = $this->stay();

        $this->post("/admin/bookings/{$booking->id}/check-in", [
            'guest' => ['first_name' => 'Amina', 'last_name' => 'Juma'],
            'document' => ['type' => 'passport', 'number' => 'TZ123456', 'verified' => true],
            'deposit' => ['payment_method_id' => $this->cash->id, 'amount' => '-5'],
        ])->assertSessionHasErrors('deposit.amount');
        $this->assertSame('confirmed', $booking->fresh()->status->value);

        $this->checkIn($booking, ['deposit' => ['payment_method_id' => $this->cash->id, 'amount' => '100000', 'reference' => 'Till 2']]);

        $payment = Payment::query()->sole();
        $this->assertSame([true, '100000.00', 'Till 2', 'RCT-2026-00001'], [$payment->is_deposit, $payment->amount, $payment->reference, $payment->receipt_number]);
        $this->assertSame(['checked_in', 'partly_paid'], [$booking->fresh()->status->value, $booking->fresh()->payment_status->value]);
        $this->assertSame('Room 101 · Double · Room only', $this->bills($booking)[0]['lines'][0]['description']);
    }

    public function test_a_balance_blocks_check_out_unless_a_manager_confirms_it(): void
    {
        $booking = $this->stay();
        $this->checkIn($booking, ['deposit' => ['payment_method_id' => $this->cash->id, 'amount' => '100000']]);
        $this->later('2026-12-04 06:00:00');

        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('unpaid', [[
            'id' => $booking->id, 'number' => $booking->number, 'guest' => 'Amina Juma', 'status' => 'checked_in', 'departure' => '2026-12-04', 'balance' => '200000.00',
        ]]));

        $this->post("/admin/bookings/{$booking->id}/check-out")
            ->assertSessionHas('error', '200,000.00 TZS is still owed. Take the payment first, or ask a manager to check the guest out with a balance.');
        $this->assertSame('checked_in', $booking->fresh()->status->value);

        $this->actingAsStaff(Role::Manager, hotel: $this->hotel);
        $this->post("/admin/bookings/{$booking->id}/check-out")
            ->assertSessionHas('error', '200,000.00 TZS is still owed. Confirm the check-out with an unpaid balance to continue.');
        $this->post("/admin/bookings/{$booking->id}/check-out", ['allow_balance' => true])->assertSessionHas('success');

        $this->assertSame(['checked_out', 'partly_paid'], [$booking->fresh()->status->value, $booking->fresh()->payment_status->value]);
        $this->assertSame('200000.00', ActivityLog::query()->where('event', 'booking.checked_out')->sole()->properties['balance']);
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('unpaid.0.status', 'checked_out')->where('unpaid.0.balance', '200000.00'));
    }

    public function test_a_paid_bill_checks_out_and_leaves_the_unpaid_list(): void
    {
        $booking = $this->stay();
        $this->checkIn($booking);
        $this->later('2026-12-04 06:00:00');
        $this->pay($booking, '300000')->assertSessionHasNoErrors();

        $this->post("/admin/bookings/{$booking->id}/check-out")->assertSessionHas('success');
        $this->assertSame('paid', $booking->fresh()->payment_status->value);
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('unpaid', []));
    }
}
