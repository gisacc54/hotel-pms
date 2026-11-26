<?php

namespace Tests\Feature\Billing;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\BookingRoom;
use App\Models\Extra;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Payment;
use App\Models\Tax;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\Support\MakesBills;
use Tests\TestCase;

/**
 * FR-7.2 extras, FR-7.10 discounts (with the receptionists' limit), FR-7.9 corrections and FR-7.12
 * split bills. Double at 118,000 a night incl. 18% VAT (rooms and extras); 3 nights for 2 adults.
 */
class ChargeTest extends TestCase
{
    use MakesBills;
    use RefreshDatabase;

    private Extra $breakfast;

    private Extra $transfer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpHotel();
        Tax::factory()->for($this->hotel)->percent('18')->create(['name' => 'VAT', 'applies_to_extras' => true]);
        $this->breakfast = Extra::factory()->for($this->hotel)->create(['name' => 'Breakfast', 'price' => '15000.00', 'pricing_mode' => 'per_person_night']);
        $this->transfer = Extra::factory()->for($this->hotel)->create(['name' => 'Airport transfer', 'price' => '50000.00', 'pricing_mode' => 'per_stay']);
    }

    public function test_extras_are_charged_at_their_price_for_the_stay_or_an_edited_price(): void
    {
        $booking = $this->stay();

        $this->post("/admin/bookings/{$booking->id}/extras", ['extra_id' => $this->breakfast->id, 'quantity' => 1, 'service_date' => '2026-12-01'])->assertSessionHasNoErrors();
        $this->post("/admin/bookings/{$booking->id}/extras", ['extra_id' => $this->transfer->id, 'quantity' => 2, 'unit_price' => '45000', 'service_date' => '2026-12-03'])->assertSessionHasNoErrors();
        $this->post("/admin/bookings/{$booking->id}/extras", ['extra_id' => $this->transfer->id, 'quantity' => 0, 'service_date' => '2026-12-03'])->assertSessionHasErrors('quantity');

        [$bill] = $this->bills($booking);
        $extras = array_values(array_filter($bill['lines'], fn (array $line): bool => $line['kind'] === 'extra'));
        $this->assertSame(
            [['Breakfast', 1, '90000.00', '90000.00', '13728.81'], ['Airport transfer', 2, '45000.00', '90000.00', '13728.81']],
            array_map(fn (array $line): array => [$line['description'], $line['quantity'], $line['unit_price'], $line['amount'], $line['tax_included']], $extras),
        );
        $this->assertSame('534000.00', $bill['totals']['total']);
        $this->assertTrue(ActivityLog::query()->where('event', 'folio.extra_posted')->latest('id')->first()->properties['price_edited']);
    }

    public function test_receptionists_discount_up_to_the_limit_managers_beyond(): void
    {
        $booking = $this->stay();
        $this->post("/admin/bookings/{$booking->id}/extras", ['extra_id' => $this->breakfast->id, 'quantity' => 1, 'service_date' => '2026-12-01'])->assertSessionHasNoErrors();

        $this->actingAsStaff(Role::Receptionist, hotel: $this->hotel);
        $this->post("/admin/bookings/{$booking->id}/discounts", ['mode' => 'percent', 'value' => '10'])->assertSessionHasErrors('reason');
        $this->post("/admin/bookings/{$booking->id}/discounts", ['mode' => 'percent', 'value' => '10', 'reason' => 'Returning guest'])->assertSessionHasNoErrors();
        $this->post("/admin/bookings/{$booking->id}/discounts", ['mode' => 'amount', 'value' => '1000', 'reason' => 'A little more'])
            ->assertSessionHasErrors(['value' => 'You can discount a bill by up to 10% (44,400.00 TZS in total). Ask a manager for more.']);

        [$bill] = $this->bills($booking);
        $discount = Arr::last($bill['lines']);
        $this->assertSame(['discount', 'Discount (10%)', '-44400.00', '-6772.88', 'Returning guest'], [$discount['kind'], $discount['description'], $discount['amount'], $discount['tax_included'], $discount['reason']]);
        $this->assertSame(['44400.00', '399600.00'], [$bill['totals']['discounts'], $bill['totals']['total']]);

        $this->actingAsStaff(Role::Manager, hotel: $this->hotel);
        $this->post("/admin/bookings/{$booking->id}/discounts", ['mode' => 'amount', 'value' => '100000', 'reason' => 'Complaint about noise'])->assertSessionHasNoErrors();
        $this->post("/admin/bookings/{$booking->id}/discounts", ['mode' => 'amount', 'value' => '300000', 'reason' => 'Too much'])
            ->assertSessionHasErrors(['value' => 'Discounts cannot exceed the charges: at most 299,600.00 TZS more.']);

        $this->actingAsStaff(Role::Housekeeping, hotel: $this->hotel);
        $this->post("/admin/bookings/{$booking->id}/discounts", ['mode' => 'amount', 'value' => '1', 'reason' => 'x'])->assertForbidden();
    }

    public function test_a_charge_is_corrected_by_a_reversing_line_with_a_reason(): void
    {
        $booking = $this->stay();
        $this->post("/admin/bookings/{$booking->id}/extras", ['extra_id' => $this->transfer->id, 'quantity' => 1, 'service_date' => '2026-12-01'])->assertSessionHasNoErrors();
        $line = FolioLine::query()->sole();

        $this->post("/admin/folio-lines/{$line->id}/reverse", [])->assertSessionHasErrors('reason');
        $this->post("/admin/folio-lines/{$line->id}/reverse", ['reason' => 'Guest took a taxi'])->assertSessionHasNoErrors();
        $this->post("/admin/folio-lines/{$line->id}/reverse", ['reason' => 'Again'])->assertSessionHas('error', 'This charge has already been corrected.');

        $correction = FolioLine::query()->where('reverses_id', $line->id)->sole();
        $this->assertSame(['-50000.00', '-7627.12', 'Guest took a taxi'], [$correction->amount, $correction->tax_included, $correction->reason]);
        [$bill] = $this->bills($booking);
        $this->assertSame([true, false], [$bill['lines'][1]['reversed'], $bill['lines'][2]['reversed']]);
        $this->assertSame('354000.00', $bill['totals']['total']);
        $this->assertSame(2, FolioLine::query()->count());
    }

    public function test_a_bill_can_be_split_between_the_guest_and_a_company(): void
    {
        $booking = $this->stay();
        $this->post("/admin/bookings/{$booking->id}/folios", ['bill_to_name' => ''])->assertSessionHasErrors('bill_to_name');
        $this->post("/admin/bookings/{$booking->id}/folios", [
            'bill_to_name' => 'Acme Safaris Ltd', 'bill_to_company' => true, 'bill_to_tax_number' => '123-456-789', 'bill_to_email' => 'accounts@acme.example',
        ])->assertSessionHasNoErrors()->assertSessionHas('success', 'Bill 2 for Acme Safaris Ltd added.');
        $company = Folio::query()->where('position', 2)->sole();
        $bookingRoom = BookingRoom::query()->where('booking_id', $booking->id)->sole();

        $this->patch("/admin/booking-rooms/{$bookingRoom->id}/folio", ['folio_id' => $company->id])->assertSessionHasNoErrors();
        $this->post("/admin/bookings/{$booking->id}/extras", ['extra_id' => $this->transfer->id, 'quantity' => 1, 'service_date' => '2026-12-01'])->assertSessionHasNoErrors();
        $this->post("/admin/bookings/{$booking->id}/extras", ['folio_id' => $company->id, 'extra_id' => $this->breakfast->id, 'quantity' => 1, 'service_date' => '2026-12-01'])->assertSessionHasNoErrors();
        $this->pay($booking, '50000')->assertSessionHasNoErrors();
        $this->pay($booking, '100000', ['folio_id' => $company->id])->assertSessionHasNoErrors();

        [$guest, $acme] = $this->bills($booking);
        $this->assertSame([['Airport transfer'], '50000.00', '0.00'], [array_column($guest['lines'], 'description'), $guest['totals']['total'], $guest['totals']['balance']]);
        $this->assertSame([['Double · Room only', 'Breakfast'], '444000.00', '344000.00'], [array_column($acme['lines'], 'description'), $acme['totals']['total'], $acme['totals']['balance']]);
        $this->assertSame([$company->id], Payment::query()->where('amount', '100000.00')->pluck('folio_id')->all());

        // Moving the transfer to the company bill: a correction on the guest's bill, the same line on Acme's.
        $transfer = FolioLine::query()->where('description', 'Airport transfer')->sole();
        $this->post("/admin/folio-lines/{$transfer->id}/move", ['folio_id' => $company->id])->assertSessionHasNoErrors();
        [$guest, $acme] = $this->bills($booking);
        $this->assertSame(['0.00', '-50000.00', '494000.00'], [$guest['totals']['total'], $guest['totals']['balance'], $acme['totals']['total']]);
        $this->assertSame('Moved to bill 2', FolioLine::query()->whereNotNull('reverses_id')->sole()->reason);

        $this->patch("/admin/booking-rooms/{$bookingRoom->id}/folio", ['folio_id' => null])->assertSessionHasNoErrors();
        $this->assertNull($bookingRoom->fresh()->folio_id);
    }
}
