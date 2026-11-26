<?php

namespace Tests\Feature\Billing;

use App\Models\Booking;
use App\Models\CancellationPolicy;
use App\Models\Extra;
use App\Models\Folio;
use App\Models\Guest;
use App\Models\Tax;
use App\Services\Billing\BillingTotals;
use App\Services\Billing\FolioStatement;
use App\Support\Money\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\MakesBills;
use Tests\TestCase;

/**
 * FR-7.1 the bill: room nights with the taxes they were priced with (a later tax change never
 * alters a bill), a cancelled booking's fee, and the dashboard's balance query agreeing with it.
 *
 * Double at 118,000 a night incl. 18% VAT; tourism levy 1,500 per person per night and a city
 * fee of 5,000 per stay, both added.
 */
class BillTest extends TestCase
{
    use MakesBills;
    use RefreshDatabase;

    private Tax $vat;

    private Tax $levy;

    private Tax $cityFee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpHotel();
        $this->vat = Tax::factory()->for($this->hotel)->percent('18')->create(['name' => 'VAT', 'sort_order' => 1, 'applies_to_extras' => true]);
        $this->levy = Tax::factory()->for($this->hotel)->fixed('1500.00')->create(['name' => 'Tourism levy', 'sort_order' => 2]);
        $this->cityFee = Tax::factory()->for($this->hotel)->fixed('5000.00', 'per_stay')->create(['name' => 'City fee', 'sort_order' => 3]);
    }

    public function test_room_nights_are_billed_with_the_taxes_they_were_priced_with(): void
    {
        $booking = $this->stay();
        [$bill] = $this->bills($booking);

        $this->assertCount(1, $bill['lines']);
        $this->assertSame([
            'kind' => 'room', 'date' => '2026-12-01', 'until' => '2026-12-03', 'description' => 'Double · Room only', 'quantity' => 3,
            'unit_price' => '118000.00', 'amount' => '354000.00', 'tax_included' => '54000.00', 'tax_added' => '14000.00', 'total' => '368000.00',
        ], Arr::only($bill['lines'][0], ['kind', 'date', 'until', 'description', 'quantity', 'unit_price', 'amount', 'tax_included', 'tax_added', 'total']));
        $this->assertSame([
            ['tax_id' => $this->vat->id, 'name' => 'VAT', 'inclusive' => true, 'amount' => '54000.00'],
            ['tax_id' => $this->levy->id, 'name' => 'Tourism levy', 'inclusive' => false, 'amount' => '9000.00'],
            ['tax_id' => $this->cityFee->id, 'name' => 'City fee', 'inclusive' => false, 'amount' => '5000.00'],
        ], $bill['taxes']);
        $this->assertSame(['300000.00', '368000.00', '368000.00'], [$bill['totals']['net'], $bill['totals']['total'], $bill['totals']['balance']]);
        // The per-stay fee is on the first night only.
        $this->assertSame(['8000.00', '3000.00', '3000.00'], DB::table('booking_room_nights')->where('booking_id', $booking->id)->orderBy('date')->pluck('tax_added')->all());

        DB::table('taxes')->where('id', $this->vat->id)->update(['rate' => '20.0000']);
        DB::table('taxes')->where('id', $this->levy->id)->update(['is_active' => false]);

        $this->assertSame('368000.00', $this->bills($booking)[0]['totals']['total']);
        $this->get("/admin/bookings/{$booking->id}/bill")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Bookings/Bill')
            ->where('bills.0.totals.total', '368000.00')
            ->where('totals.balance', '368000.00')
            ->where('booking.payment_status', 'unpaid'));
    }

    public function test_a_cancelled_booking_is_billed_its_fee_and_a_deposit_becomes_credit(): void
    {
        $policy = CancellationPolicy::factory()->for($this->hotel)->nonRefundable()->create();
        $this->inHotel($this->hotel, fn () => $this->plan->forceFill(['cancellation_policy_id' => $policy->id])->save());
        $booking = $this->stay();
        $this->pay($booking, '400000')->assertSessionHasNoErrors();
        $this->assertSame('paid', $booking->fresh()->payment_status->value);

        $this->post("/admin/bookings/{$booking->id}/cancel", ['reason' => 'Plans changed'])->assertSessionHasNoErrors();

        $booking->refresh();
        [$bill] = $this->bills($booking);
        $this->assertSame([['fee', 'Cancellation fee', (string) $booking->cancellation_fee]], array_map(fn (array $line): array => [$line['kind'], $line['description'], $line['amount']], $bill['lines']));
        $this->assertTrue(Money::of($booking->cancellation_fee, 'TZS')->isPositive());
        $this->assertSame(Money::of($booking->cancellation_fee, 'TZS')->minus(Money::of('400000', 'TZS'))->toDecimal(), $bill['totals']['balance']);
    }

    public function test_a_booking_written_without_model_events_still_gets_its_main_bill(): void
    {
        $booking = Booking::withoutEvents(fn () => Booking::factory()->for($this->hotel)->create(['guest_id' => Guest::factory()->for($this->hotel)->create()->id]));
        $this->assertSame(0, Folio::query()->where('booking_id', $booking->id)->count());

        $this->get("/admin/bookings/{$booking->id}/bill")->assertOk()->assertInertia(fn (Assert $page) => $page->has('bills', 1)->where('bills.0.position', 1));
        $this->assertSame(1, Folio::query()->where('booking_id', $booking->id)->count());
    }

    public function test_the_balance_query_agrees_with_the_bill(): void
    {
        $booking = $this->stay();
        $breakfast = Extra::factory()->for($this->hotel)->create(['name' => 'Breakfast', 'price' => '15000.00', 'pricing_mode' => 'per_person_night']);

        $this->post("/admin/bookings/{$booking->id}/extras", ['extra_id' => $breakfast->id, 'quantity' => 1, 'service_date' => '2026-12-01'])->assertSessionHasNoErrors();
        $this->post("/admin/bookings/{$booking->id}/discounts", ['mode' => 'percent', 'value' => '10', 'reason' => 'Returning guest'])->assertSessionHasNoErrors();
        $this->pay($booking, '50000')->assertSessionHasNoErrors();

        // Rooms 368,000 + breakfast 90,000 (2 × 3 nights) − 10% of 444,000 − 50,000 paid.
        $balance = Money::sum(array_map(fn (FolioStatement $statement): Money => $statement->balance(), $this->statements($booking)), 'TZS')->toDecimal();
        $this->assertSame('363600.00', $balance);
        $this->assertSame([$booking->id => '363600.00'], $this->inHotel($this->hotel, fn (): array => app(BillingTotals::class)->balances([$booking->id])));

        $cancelled = $this->stay('2026-12-10', '2026-12-12');
        $this->post("/admin/bookings/{$cancelled->id}/cancel", ['reason' => 'No longer travelling'])->assertSessionHasNoErrors();
        $this->assertSame('0.00', $this->inHotel($this->hotel, fn (): array => app(BillingTotals::class)->balances([$cancelled->id]))[$cancelled->id]);
    }
}
