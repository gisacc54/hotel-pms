<?php

namespace App\Services\Pricing;

use App\Enums\TaxBasis;
use App\Enums\TaxCalculation;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;

/**
 * Taxes and levies on one charge line (FR-2.10), e.g. one night of a room sold at A for P guests:
 *
 * 1. included fixed amounts (× P when per person; per-stay ones on the first line of a stay);
 * 2. included percentages share what is left: tax_i = round((A − included fixed) × r_i ÷ (100 + R)),
 *    R being the sum of the included rates;
 * 3. net = A − all included taxes;
 * 4. added percentages on the net (no tax on tax): round(net × r ÷ 100);
 * 5. added fixed amounts like step 1.
 *
 * Every line is rounded half up to the currency's minor units; totals are sums of the lines.
 */
final class TaxCalculator
{
    /**
     * @param  list<TaxRule>  $rules  in the order they should be listed
     */
    public function forLine(Money $price, array $rules, int $persons, bool $firstOfStay = true): TaxBreakdown
    {
        $persons = max(1, $persons);
        $lines = [];

        $includedFixed = [];

        foreach ($rules as $rule) {
            if ($rule->inclusive && $rule->calculation === TaxCalculation::Fixed && ($amount = $this->fixedAmount($rule, $persons, $firstOfStay)) !== null) {
                $includedFixed[$rule->id] = $amount;
            }
        }

        $base = $price->minus(Money::sum(array_values($includedFixed), $price->currency));
        $includedRates = array_values(array_filter($rules, fn (TaxRule $rule): bool => $rule->inclusive && $rule->calculation === TaxCalculation::Percent));
        $totalRate = array_reduce($includedRates, fn (BigDecimal $sum, TaxRule $rule): BigDecimal => $sum->plus($rule->rate), BigDecimal::zero());

        $includedPercent = [];

        foreach ($includedRates as $rule) {
            $includedPercent[$rule->id] = $base->ratio($rule->rate, BigDecimal::of(100)->plus($totalRate));
        }

        $net = $base->minus(Money::sum(array_values($includedPercent), $price->currency));

        foreach ($rules as $rule) {
            $amount = match (true) {
                $rule->inclusive && $rule->calculation === TaxCalculation::Fixed => $includedFixed[$rule->id] ?? null,
                $rule->inclusive => $includedPercent[$rule->id],
                $rule->calculation === TaxCalculation::Percent => $net->percent($rule->rate),
                default => $this->fixedAmount($rule, $persons, $firstOfStay),
            };

            if ($amount !== null) {
                $lines[] = new TaxLine($rule->id, $rule->name, $rule->inclusive, $amount);
            }
        }

        return new TaxBreakdown($price, $net, $lines);
    }

    /**
     * A stay of several nights: each night is a line (per-stay taxes on the first night only);
     * the result sums the nights' rounded lines per tax.
     *
     * @param  list<Money>  $nights  price of each night
     * @param  list<TaxRule>  $rules
     */
    public function forStay(array $nights, array $rules, int $persons): TaxBreakdown
    {
        $currency = $nights[0]->currency;
        $breakdowns = array_map(fn (Money $night, int $index): TaxBreakdown => $this->forLine($night, $rules, $persons, $index === 0), $nights, array_keys($nights));

        $lines = [];

        foreach ($rules as $rule) {
            $amounts = [];

            foreach ($breakdowns as $breakdown) {
                foreach ($breakdown->lines as $line) {
                    if ($line->taxId === $rule->id) {
                        $amounts[] = $line->amount;
                    }
                }
            }

            if ($amounts !== []) {
                $lines[] = new TaxLine($rule->id, $rule->name, $rule->inclusive, Money::sum($amounts, $currency));
            }
        }

        return new TaxBreakdown(
            Money::sum($nights, $currency),
            Money::sum(array_map(fn (TaxBreakdown $breakdown): Money => $breakdown->net, $breakdowns), $currency),
            $lines,
        );
    }

    private function fixedAmount(TaxRule $rule, int $persons, bool $firstOfStay): ?Money
    {
        return match ($rule->basis) {
            TaxBasis::PerNight => $rule->amount,
            TaxBasis::PerPersonNight => $rule->amount->multipliedBy($persons),
            TaxBasis::PerStay => $firstOfStay ? $rule->amount : null,
            TaxBasis::PerPersonStay => $firstOfStay ? $rule->amount->multipliedBy($persons) : null,
            null => null,
        };
    }
}
