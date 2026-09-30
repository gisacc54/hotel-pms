<?php

namespace App\Support\Money;

use App\Enums\AdjustmentType;
use Brick\Math\BigDecimal;

/**
 * A signed change to a price: "−10 %" or "+5,000.00". Used by derived rate plans (FR-2.7),
 * occupancy prices (FR-2.6) and bulk price updates (FR-3.4). The result is rounded like any
 * other money result.
 */
final class Adjustment
{
    public function __construct(
        public readonly AdjustmentType $type,
        public readonly BigDecimal $value,
    ) {}

    public static function of(AdjustmentType|string $type, string|int $value): self
    {
        return new self($type instanceof AdjustmentType ? $type : AdjustmentType::from($type), BigDecimal::of($value));
    }

    /**
     * The adjusted price, rounded once: round(price × (100 + percent) / 100) or price + amount.
     */
    public function applyTo(Money $price): Money
    {
        return match ($this->type) {
            AdjustmentType::Percent => $price->ratio(BigDecimal::of(100)->plus($this->value), 100),
            AdjustmentType::Amount => $price->plus(Money::of($this->value, $price->currency)),
        };
    }
}
