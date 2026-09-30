<?php

namespace App\Rules;

use App\Enums\AdjustmentType;
use App\Support\Money\CurrencyScale;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A signed price change: a percentage above −100 and at most +1000 with up to 4 decimals, or
 * an amount in the hotel currency (e.g. "-10", "12.5", "-5000"). Zero is allowed (same price).
 */
final class AdjustmentValue implements ValidationRule
{
    public function __construct(
        private readonly ?AdjustmentType $type,
        private readonly string $currency,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->type === null) {
            return;
        }

        $value = is_int($value) ? (string) $value : $value;
        $scale = CurrencyScale::of($this->currency);
        $pattern = match ($this->type) {
            AdjustmentType::Percent => '/^-?\d{1,4}(\.\d{1,4})?$/',
            AdjustmentType::Amount => $scale > 0 ? '/^-?\d{1,13}(\.\d{1,'.$scale.'})?$/' : '/^-?\d{1,13}$/',
        };

        if (! is_string($value) || preg_match($pattern, $value) !== 1) {
            $fail(__('validation.adjustment', ['decimals' => $this->type === AdjustmentType::Percent ? 4 : $scale]));

            return;
        }

        if ($this->type === AdjustmentType::Percent && (BigDecimal::of($value)->isLessThanOrEqualTo(-100) || BigDecimal::of($value)->isGreaterThan(1000))) {
            $fail(__('validation.adjustment_percent'));
        }
    }
}
