<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A document number format (FR-2.14): exactly one {n} (the gapless number), at most one {year},
 * and otherwise letters, digits, spaces and . _ / - (e.g. "INV-{year}-{n}").
 */
final class DocumentNumberFormat implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)
            || substr_count($value, '{n}') !== 1
            || substr_count($value, '{year}') > 1
            || preg_match('/^[A-Za-z0-9 ._\/-]*$/', str_replace(['{n}', '{year}'], '', $value)) !== 1) {
            $fail(__('validation.document_number_format'));
        }
    }
}
