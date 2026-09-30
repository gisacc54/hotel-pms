<?php

namespace App\Rules;

use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A percentage above 0 and at most 100 with up to 4 decimals (tax rates, cancellation fees).
 */
final class Percentage implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = is_int($value) ? (string) $value : $value;

        if (! is_string($value) || preg_match('/^\d{1,3}(\.\d{1,4})?$/', $value) !== 1
            || BigDecimal::of($value)->isZero() || BigDecimal::of($value)->isGreaterThan(100)) {
            $fail(__('validation.percentage'));
        }
    }
}
