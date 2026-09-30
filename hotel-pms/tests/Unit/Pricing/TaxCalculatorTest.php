<?php

namespace Tests\Unit\Pricing;

use App\Enums\ExtraPricingMode;
use App\Enums\TaxBasis;
use App\Models\Extra;
use App\Services\Pricing\ExtraCalculator;
use App\Services\Pricing\TaxBreakdown;
use App\Services\Pricing\TaxCalculator;
use App\Services\Pricing\TaxRule;
use App\Support\Money\Money;
use Tests\TestCase;

/**
 * FR-2.10 taxes (CLAUDE.md "Testing": taxes and extras): included percentages are taken out of
 * the price, added ones are charged on the net; fixed amounts per night, stay or person; every
 * line rounded half up.
 */
class TaxCalculatorTest extends TestCase
{
    private function tzs(string $amount): Money
    {
        return Money::of($amount, 'TZS');
    }

    /**
     * @return array<string, string> tax name => amount
     */
    private function lines(TaxBreakdown $breakdown): array
    {
        $lines = [];

        foreach ($breakdown->lines as $line) {
            $lines[$line->name] = $line->amount->toDecimal();
        }

        return $lines;
    }

    public function test_an_included_vat_is_taken_out_of_the_price(): void
    {
        $result = (new TaxCalculator)->forLine($this->tzs('118000'), [TaxRule::percent(1, 'VAT', '18', true)], 2);

        $this->assertSame(['VAT' => '18000.00'], $this->lines($result));
        $this->assertSame(['100000.00', '18000.00', '0.00', '118000.00'], [$result->net->toDecimal(), $result->includedTotal()->toDecimal(), $result->addedTotal()->toDecimal(), $result->total()->toDecimal()]);
    }

    public function test_added_taxes_are_charged_on_the_net_without_tax_on_tax(): void
    {
        $rules = [
            TaxRule::percent(1, 'VAT', '18', true),
            TaxRule::percent(2, 'Service', '10', false),
            TaxRule::fixed(3, 'Tourism levy', $this->tzs('1500'), TaxBasis::PerPersonNight, false),
        ];

        $result = (new TaxCalculator)->forLine($this->tzs('118000'), $rules, 2);

        $this->assertSame(['VAT' => '18000.00', 'Service' => '10000.00', 'Tourism levy' => '3000.00'], $this->lines($result));
        $this->assertSame('131000.00', $result->total()->toDecimal());
        $this->assertSame(
            ['price' => '118000.00', 'net' => '100000.00', 'included' => '18000.00', 'added' => '13000.00', 'total' => '131000.00'],
            array_diff_key($result->toArray(), ['lines' => true]),
        );
    }

    public function test_included_fixed_amounts_come_out_before_included_percentages(): void
    {
        $rules = [TaxRule::fixed(1, 'City fee', $this->tzs('5000'), TaxBasis::PerStay, true), TaxRule::percent(2, 'VAT', '18', true)];

        $result = (new TaxCalculator)->forLine($this->tzs('118000'), $rules, 1);

        $this->assertSame(['City fee' => '5000.00', 'VAT' => '17237.29'], $this->lines($result), '113,000 × 18 ÷ 118 = 17,237.288…');
        $this->assertSame('95762.71', $result->net->toDecimal());
        $this->assertSame('118000.00', $result->total()->toDecimal());
    }

    public function test_several_included_percentages_share_the_price(): void
    {
        $rules = [TaxRule::percent(1, 'VAT', '18', true), TaxRule::percent(2, 'Levy', '2', true)];

        $result = (new TaxCalculator)->forLine($this->tzs('120000'), $rules, 2);

        $this->assertSame(['VAT' => '18000.00', 'Levy' => '2000.00'], $this->lines($result));
        $this->assertSame('100000.00', $result->net->toDecimal());
    }

    public function test_each_line_is_rounded_half_up(): void
    {
        $result = (new TaxCalculator)->forLine($this->tzs('100'), [TaxRule::percent(1, 'VAT', '18', true)], 1);

        $this->assertSame(['VAT' => '15.25'], $this->lines($result), '100 × 18 ÷ 118 = 15.254…');
        $this->assertSame('84.75', $result->net->toDecimal());
    }

    public function test_per_stay_amounts_are_charged_once_per_stay(): void
    {
        $rules = [
            TaxRule::fixed(1, 'Levy', $this->tzs('1500'), TaxBasis::PerPersonNight, false),
            TaxRule::fixed(2, 'Registration', $this->tzs('2000'), TaxBasis::PerPersonStay, false),
            TaxRule::fixed(3, 'Room fee', $this->tzs('1000'), TaxBasis::PerNight, false),
        ];

        $stay = (new TaxCalculator)->forStay([$this->tzs('100000'), $this->tzs('120000'), $this->tzs('100000')], $rules, 2);

        $this->assertSame(['Levy' => '9000.00', 'Registration' => '4000.00', 'Room fee' => '3000.00'], $this->lines($stay));
        $this->assertSame(['320000.00', '336000.00'], [$stay->price->toDecimal(), $stay->total()->toDecimal()]);

        $secondNight = (new TaxCalculator)->forLine($this->tzs('100000'), $rules, 2, firstOfStay: false);
        $this->assertArrayNotHasKey('Registration', $this->lines($secondNight));
    }

    public function test_extras_are_charged_per_stay_night_or_person(): void
    {
        $calculator = new ExtraCalculator;
        $extra = fn (ExtraPricingMode $mode): Extra => (new Extra)->forceFill(['price' => '20000.00', 'pricing_mode' => $mode]);

        $this->assertSame('20000.00', $calculator->charge($extra(ExtraPricingMode::PerStay), 3, 2, 'TZS')->toDecimal());
        $this->assertSame('60000.00', $calculator->charge($extra(ExtraPricingMode::PerNight), 3, 2, 'TZS')->toDecimal());
        $this->assertSame('40000.00', $calculator->charge($extra(ExtraPricingMode::PerPerson), 3, 2, 'TZS')->toDecimal());
        $this->assertSame('120000.00', $calculator->charge($extra(ExtraPricingMode::PerPersonNight), 3, 2, 'TZS')->toDecimal());
    }
}
