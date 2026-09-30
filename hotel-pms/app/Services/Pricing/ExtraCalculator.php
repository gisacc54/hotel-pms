<?php

namespace App\Services\Pricing;

use App\Enums\ExtraPricingMode;
use App\Models\Extra;
use App\Support\Money\Money;

/**
 * The charge for an extra (FR-2.11): its price once per stay, per night, per person or per
 * person per night (persons = adults + children). Charged to folios from Milestone 4.
 */
final class ExtraCalculator
{
    public function charge(Extra $extra, int $nights, int $persons, string $currency): Money
    {
        $price = Money::of($extra->price, $currency);

        return match ($extra->pricing_mode) {
            ExtraPricingMode::PerStay => $price,
            ExtraPricingMode::PerNight => $price->multipliedBy(max(1, $nights)),
            ExtraPricingMode::PerPerson => $price->multipliedBy(max(1, $persons)),
            ExtraPricingMode::PerPersonNight => $price->multipliedBy(max(1, $persons) * max(1, $nights)),
        };
    }
}
