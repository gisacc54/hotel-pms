<?php

namespace Tests\Feature\Billing;

use App\Enums\Role;
use App\Models\Hotel;
use App\Models\Payment;
use App\Models\PaymentMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\MakesBills;
use Tests\TestCase;

/**
 * FR-9.4 end-of-day report: a hotel date's payments by method (and currency) and by staff member;
 * a correction counts on the day it is entered, so earlier days never change.
 */
class EndOfDayReportTest extends TestCase
{
    use MakesBills;
    use RefreshDatabase;

    public function test_the_report_totals_a_day_by_method_and_staff_member(): void
    {
        $this->setUpHotel('100000.00');
        Hotel::query()->whereKey($this->hotel->id)->update(['second_currency' => 'USD', 'exchange_rate' => '2650.000000']);
        $this->forgetHotelContext();
        $card = PaymentMethod::factory()->for($this->hotel)->create(['name' => 'Visa', 'type' => 'card']);
        $first = $this->stay();
        $second = $this->stay('2026-12-05', '2026-12-07');

        $this->pay($first, '100000')->assertSessionHasNoErrors();
        $receptionist = $this->actingAsStaff(Role::Receptionist, hotel: $this->hotel);
        $this->pay($second, '50', ['payment_method_id' => $card->id, 'currency' => 'USD'])->assertSessionHasNoErrors();

        $this->get('/admin/reports/end-of-day?date=2026-12-01')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Reports/EndOfDay')
            ->where('report.totals', ['received' => '232500.00', 'refunded' => '0.00', 'reversed' => '0.00', 'net' => '232500.00'])
            ->where('report.methods', [
                ['method' => 'Cash', 'type' => 'cash', 'currency' => 'TZS', 'count' => 1, 'received' => '100000.00', 'refunded' => '0.00', 'reversed' => '0.00', 'net' => '100000.00', 'net_main' => '100000.00'],
                ['method' => 'Visa', 'type' => 'card', 'currency' => 'USD', 'count' => 1, 'received' => '50.00', 'refunded' => '0.00', 'reversed' => '0.00', 'net' => '50.00', 'net_main' => '132500.00'],
            ])
            ->where('report.staff', collect([
                ['name' => $this->staff->name, 'count' => 1, 'net' => '100000.00'],
                ['name' => $receptionist->name, 'count' => 1, 'net' => '132500.00'],
            ])->sortBy('name')->values()->all())
            ->has('report.rows', 2));

        // Next day: a refund and a reversal count on that day; the first day stays as it was.
        $this->later('2026-12-02 07:00:00');
        $this->actingAsStaff(Role::Accountant, hotel: $this->hotel);
        $cash = Payment::query()->where('currency', 'TZS')->sole();
        $usd = Payment::query()->where('currency', 'USD')->sole();
        $this->post("/admin/payments/{$cash->id}/refund", ['amount' => '20000', 'reason' => 'Overcharge'])->assertSessionHasNoErrors();
        $this->post("/admin/payments/{$usd->id}/reverse", ['reason' => 'Card declined later'])->assertSessionHasNoErrors();

        $this->get('/admin/reports/end-of-day')->assertInertia(fn (Assert $page) => $page
            ->where('report.date', '2026-12-02')
            ->where('report.totals', ['received' => '0.00', 'refunded' => '-20000.00', 'reversed' => '-132500.00', 'net' => '-152500.00']));
        $this->get('/admin/reports/end-of-day?date=2026-12-01')->assertInertia(fn (Assert $page) => $page->where('report.totals.net', '232500.00'));
        $this->get('/admin/reports/end-of-day?date=2027-01-01')->assertInertia(fn (Assert $page) => $page->where('report.date', '2026-12-02'));

        $this->get('/admin/reports/end-of-day/print?date=2026-12-01')->assertOk()->assertSee('RCT-2026-00002');
        $this->assertStringStartsWith('%PDF', (string) $this->get('/admin/reports/end-of-day/pdf?date=2026-12-01')->assertOk()->getContent());

        $this->actingAsStaff(Role::Housekeeping, hotel: $this->hotel);
        $this->get('/admin/reports/end-of-day')->assertForbidden();
    }
}
