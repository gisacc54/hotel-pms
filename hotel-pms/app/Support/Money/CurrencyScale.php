<?php

namespace App\Support\Money;

use NumberFormatter;

/**
 * The number of minor units (decimal places) a currency is rounded to: ICU's value (TZS 2,
 * UGX 0, USD 2…), overridable in config/pms.php "currency_scale", never above 2 because money
 * columns are numeric(15,2).
 */
final class CurrencyScale
{
    /**
     * @var array<string, int>
     */
    private static array $cache = [];

    public static function of(string $currency): int
    {
        $currency = strtoupper($currency);

        return self::$cache[$currency] ??= self::resolve($currency);
    }

    private static function resolve(string $currency): int
    {
        $configured = config('pms.currency_scale.'.$currency);

        if (is_int($configured)) {
            return max(0, min(2, $configured));
        }

        $formatter = new NumberFormatter('en@currency='.$currency, NumberFormatter::CURRENCY);
        $digits = $formatter->getAttribute(NumberFormatter::FRACTION_DIGITS);

        return is_int($digits) ? max(0, min(2, $digits)) : 2;
    }
}
