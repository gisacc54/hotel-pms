<?php

namespace Tests\Feature\Setup;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Extra;
use App\Models\Hotel;
use App\Models\PaymentMethod;
use App\Models\Tax;
use App\Services\Pricing\TaxRules;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Hotel setup lists: taxes (FR-2.10, Admin only), extras (FR-2.11, Admin + Manager) and payment
 * methods (FR-2.12, Admin only).
 */
class SetupListsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admins_manage_taxes(): void
    {
        $this->actingAsStaff(Role::Admin);

        $this->post('/admin/taxes', ['name' => 'VAT', 'calculation' => 'percent', 'rate' => '18', 'is_inclusive' => true, 'applies_to_extras' => true])
            ->assertRedirect('/admin/taxes');
        $this->post('/admin/taxes', ['name' => 'Tourism levy', 'calculation' => 'fixed', 'amount' => '1500', 'basis' => 'per_person_night', 'is_inclusive' => false, 'applies_to_extras' => true, 'rate' => '5'])
            ->assertSessionHasNoErrors();

        $vat = Tax::query()->where('name', 'VAT')->sole();
        $levy = Tax::query()->where('name', 'Tourism levy')->sole();
        $this->assertSame(['18.0000', true, true], [$vat->rate, $vat->is_inclusive, $vat->applies_to_extras]);
        $this->assertSame(['1500.00', null, false], [$levy->amount, $levy->rate, $levy->applies_to_extras], 'fixed taxes never apply to extras');
        $this->assertTrue(ActivityLog::query()->where('event', 'tax.created')->where('subject_id', $vat->id)->exists());

        $this->assertSame(['VAT', 'Tourism levy'], array_map(fn ($rule) => $rule->name, $this->inHotel($vat->hotel_id, fn () => app(TaxRules::class)->forRooms())));
        $this->assertSame(['VAT'], array_map(fn ($rule) => $rule->name, $this->inHotel($vat->hotel_id, fn () => app(TaxRules::class)->forExtras())));

        $this->get('/admin/taxes')->assertInertia(fn (Assert $page) => $page->component('Taxes/Index')->has('taxes', 2));
    }

    public function test_taxes_are_validated(): void
    {
        $this->actingAsStaff(Role::Admin);
        $cases = [
            'rate' => ['calculation' => 'percent', 'rate' => '0'],
            'amount' => ['calculation' => 'fixed', 'amount' => '', 'basis' => 'per_stay'],
            'basis' => ['calculation' => 'fixed', 'amount' => '100', 'basis' => 'per_week'],
            'applies_to_rooms' => ['calculation' => 'percent', 'rate' => '5', 'applies_to_rooms' => false, 'applies_to_extras' => false],
        ];

        foreach ($cases as $field => $payload) {
            $this->from('/admin/taxes/create')->post('/admin/taxes', ['name' => 'X', ...$payload])->assertSessionHasErrors($field);
        }
    }

    public function test_extras_and_payment_methods(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);

        $this->post('/admin/extras', ['name' => 'Breakfast', 'price' => '15000', 'pricing_mode' => 'per_person_night'])->assertRedirect('/admin/extras');
        $this->post('/admin/extras', ['name' => 'Welcome drink', 'price' => '0', 'pricing_mode' => 'per_stay'])->assertSessionHasNoErrors();
        $this->from('/admin/extras/create')->post('/admin/extras', ['name' => 'Bad', 'price' => '-1', 'pricing_mode' => 'per_stay'])->assertSessionHasErrors('price');
        $this->assertSame(['15000.00', '0.00'], Extra::query()->orderBy('id')->pluck('price')->all());

        $this->post('/admin/payment-methods', ['name' => 'M-Pesa', 'type' => 'mobile_money'])->assertRedirect('/admin/payment-methods');
        $this->from('/admin/payment-methods/create')->post('/admin/payment-methods', ['name' => 'm-pesa', 'type' => 'cash'])->assertSessionHasErrors('name');
        $method = PaymentMethod::query()->sole();
        $this->put("/admin/payment-methods/{$method->id}", ['name' => 'M-Pesa', 'type' => 'mobile_money', 'is_active' => false])->assertRedirect('/admin/payment-methods');
        $this->assertFalse($method->fresh()->is_active);
        $this->assertNotNull($admin);
    }

    public function test_the_default_payment_methods_are_seeded_once(): void
    {
        $hotel = Hotel::factory()->create();

        $this->seed(PaymentMethodSeeder::class);
        $this->seed(PaymentMethodSeeder::class);

        $this->assertSame(['Cash', 'Card', 'Mobile money', 'Bank transfer'], $this->inHotel($hotel, fn () => PaymentMethod::query()->orderBy('sort_order')->pluck('name')->all()));
    }

    public function test_each_list_is_limited_to_its_roles(): void
    {
        $manager = $this->actingAsStaff(Role::Manager);
        $this->get('/admin/extras')->assertOk();
        $this->get('/admin/taxes')->assertForbidden();
        $this->post('/admin/taxes', ['name' => 'X', 'calculation' => 'percent', 'rate' => '5'])->assertForbidden();
        $this->get('/admin/payment-methods')->assertForbidden();

        $this->actingAsStaff(Role::Receptionist, [], $manager->hotel);
        $this->get('/admin/extras')->assertForbidden();
        $this->post('/admin/extras', ['name' => 'X', 'price' => '1', 'pricing_mode' => 'per_stay'])->assertForbidden();
        $this->assertSame(0, Tax::query()->count() + Extra::query()->count());
    }
}
