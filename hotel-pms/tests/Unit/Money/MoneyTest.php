<?php

namespace Tests\Unit\Money;

use App\Enums\AdjustmentType;
use App\Support\Money\Adjustment;
use App\Support\Money\Money;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Rule 3: money is exact decimals, never floats; every result is rounded half up (away from zero)
 * to the currency's minor units.
 */
class MoneyTest extends TestCase
{
    public function test_amounts_are_rounded_half_up_to_the_currencys_minor_units(): void
    {
        $this->assertSame('150000.00', Money::of('150000', 'TZS')->toDecimal());
        $this->assertSame('10.13', Money::of('10.125', 'usd')->toDecimal());
        $this->assertSame('-10.13', Money::of('-10.125', 'USD')->toDecimal(), 'half away from zero');
        $this->assertSame('100001', Money::of('100000.5', 'UGX')->toDecimal(), 'UGX has no minor units');
        $this->assertSame('0.30', Money::of('0.1', 'USD')->plus(Money::of('0.2', 'USD'))->toDecimal(), 'no float drift');
    }

    public function test_arithmetic(): void
    {
        $price = Money::of('150000.00', 'TZS');

        $this->assertSame('27000.00', $price->percent('18')->toDecimal());
        $this->assertSame('22881.36', $price->ratio('18', '118')->toDecimal(), 'the 18 % included in 150,000');
        $this->assertSame('300000.00', $price->multipliedBy(2)->toDecimal());
        $this->assertSame('149999.99', $price->minus(Money::of('0.01', 'TZS'))->toDecimal());
        $this->assertSame('450000.00', Money::sum([$price, $price, $price], 'TZS')->toDecimal());
        $this->assertTrue(Money::zero('TZS')->isZero());
        $this->assertSame(['amount' => '150000.00', 'currency' => 'TZS'], $price->jsonSerialize());
    }

    public function test_adjustments(): void
    {
        $price = Money::of('100.05', 'USD');

        $this->assertSame('50.03', Adjustment::of(AdjustmentType::Percent, '-50')->applyTo($price)->toDecimal());
        $this->assertSame('120.06', Adjustment::of('percent', '20')->applyTo($price)->toDecimal());
        $this->assertSame('95.05', Adjustment::of('amount', '-5')->applyTo($price)->toDecimal());
    }

    public function test_currencies_never_mix(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::of('1', 'USD')->plus(Money::of('1', 'TZS'));
    }
}
