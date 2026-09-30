<?php

namespace App\Services\Pricing;

use App\Support\Money\Money;

/**
 * One tax on one charge: included in the price or added on top.
 */
final class TaxLine
{
    public function __construct(
        public readonly int $taxId,
        public readonly string $name,
        public readonly bool $inclusive,
        public readonly Money $amount,
    ) {}
}
