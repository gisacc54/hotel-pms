<?php

namespace App\Services\Pricing;

use App\Enums\TaxBasis;
use App\Enums\TaxCalculation;
use App\Models\Tax;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;

/**
 * A tax or levy as the calculator needs it (FR-2.10), independent of Eloquent.
 */
final class TaxRule
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly TaxCalculation $calculation,
        public readonly ?BigDecimal $rate,
        public readonly ?Money $amount,
        public readonly ?TaxBasis $basis,
        public readonly bool $inclusive,
    ) {}

    public static function fromModel(Tax $tax, string $currency): self
    {
        return new self(
            (int) $tax->id,
            $tax->name,
            $tax->calculation,
            $tax->rate !== null ? BigDecimal::of($tax->rate) : null,
            $tax->amount !== null ? Money::of($tax->amount, $currency) : null,
            $tax->basis,
            $tax->is_inclusive,
        );
    }

    public static function percent(int $id, string $name, string $rate, bool $inclusive): self
    {
        return new self($id, $name, TaxCalculation::Percent, BigDecimal::of($rate), null, null, $inclusive);
    }

    public static function fixed(int $id, string $name, Money $amount, TaxBasis $basis, bool $inclusive): self
    {
        return new self($id, $name, TaxCalculation::Fixed, null, $amount, $basis, $inclusive);
    }
}
