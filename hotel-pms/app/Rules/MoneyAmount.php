<?php

namespace App\Rules;

use App\Support\Money\CurrencyScale;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A money amount typed as a decimal string in the hotel currency (rule 3: never a float): digits,
 * at most the currency's minor units after the point, up to 13 digits before it (numeric(15,2)),
 * and above zero unless zero is allowed.
 */
final class MoneyAmount implements ValidationRule
{
    private function __construct(
        private readonly string $currency,
        private readonly bool $allowZero,
    ) {}

    public static function positive(string $currency): self
    {
        return new self($currency, false);
    }

    public static function nonNegative(string $currency): self
    {
        return new self($currency, true);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $scale = CurrencyScale::of($this->currency);
        $pattern = $scale > 0 ? '/^\d{1,13}(\.\d{1,'.$scale.'})?$/' : '/^\d{1,13}$/';

        if (! is_string($value) && ! is_int($value)) {
            $fail(__('validation.money', ['currency' => $this->currency, 'decimals' => $scale]));

            return;
        }

        $value = (string) $value;

        if (preg_match($pattern, $value) !== 1) {
            $fail(__('validation.money', ['currency' => $this->currency, 'decimals' => $scale]));

            return;
        }

        if (! $this->allowZero && BigDecimal::of($value)->isZero()) {
            $fail(__('validation.money_positive'));
        }
    }
}
