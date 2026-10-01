<?php

namespace App\Support\Money;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * An exact amount of money in one currency (CLAUDE.md rule 3: never a float). Every result is
 * rounded half up (away from zero) to the currency's minor units, so each calculated line is
 * final and totals are sums of rounded lines. Amounts come from and go to the database and the
 * browser as decimal strings such as "150000.00".
 */
final class Money implements JsonSerializable, Stringable
{
    private function __construct(
        private readonly BigDecimal $amount,
        public readonly string $currency,
    ) {}

    /**
     * @param  BigNumber|int|string  $amount  a decimal string ("1500.5"), never a float
     */
    public static function of(BigNumber|int|string $amount, string $currency): self
    {
        $currency = strtoupper($currency);

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException("Invalid currency code [{$currency}].");
        }

        return new self(BigDecimal::of($amount)->toScale(CurrencyScale::of($currency), RoundingMode::HalfUp), $currency);
    }

    public static function zero(string $currency): self
    {
        return self::of(0, $currency);
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        return self::of($this->amount->plus($other->amount), $this->currency);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);

        return self::of($this->amount->minus($other->amount), $this->currency);
    }

    /**
     * @param  BigNumber|int|string  $factor  e.g. a quantity or "1.20"
     */
    public function multipliedBy(BigNumber|int|string $factor): self
    {
        return self::of($this->amount->multipliedBy($factor), $this->currency);
    }

    /**
     * $percent % of this amount, rounded (e.g. percent("18") of 1000.00 = 180.00).
     */
    public function percent(BigNumber|int|string $percent): self
    {
        return self::of($this->amount->multipliedBy($percent)->dividedBy(100, 10, RoundingMode::HalfUp), $this->currency);
    }

    /**
     * This amount × $numerator ÷ $denominator in one rounding step (used to take an included tax
     * out of a price: amount × rate ÷ (100 + total rate)).
     */
    public function ratio(BigNumber|int|string $numerator, BigNumber|int|string $denominator): self
    {
        return self::of($this->amount->multipliedBy($numerator)->dividedBy($denominator, 10, RoundingMode::HalfUp), $this->currency);
    }

    /**
     * @param  list<self>  $amounts
     */
    public static function sum(array $amounts, string $currency): self
    {
        return array_reduce($amounts, fn (self $total, self $amount): self => $total->plus($amount), self::zero($currency));
    }

    public function isZero(): bool
    {
        return $this->amount->isZero();
    }

    public function isPositive(): bool
    {
        return $this->amount->isPositive();
    }

    public function isNegative(): bool
    {
        return $this->amount->isNegative();
    }

    public function compareTo(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->amount->compareTo($other->amount);
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->amount->compareTo($other->amount) === 0;
    }

    public function amount(): BigDecimal
    {
        return $this->amount;
    }

    /**
     * The amount as a plain decimal string at the currency's scale, e.g. "150000.00".
     */
    public function toDecimal(): string
    {
        return (string) $this->amount;
    }

    public function __toString(): string
    {
        return $this->toDecimal();
    }

    /**
     * For text such as emails: "150,000.00 TZS", grouped with the locale's separators. Works on
     * the decimal string itself, never through a float.
     */
    public function format(string $locale = 'en'): string
    {
        $symbols = new \NumberFormatter($locale, \NumberFormatter::DECIMAL);
        $grouping = $symbols->getSymbol(\NumberFormatter::GROUPING_SEPARATOR_SYMBOL);
        $decimal = $symbols->getSymbol(\NumberFormatter::DECIMAL_SEPARATOR_SYMBOL);

        [$whole, $fraction] = array_pad(explode('.', ltrim($this->toDecimal(), '-')), 2, null);
        $grouped = ltrim(strrev(chunk_split(strrev($whole), 3, $grouping)), $grouping);
        $sign = $this->isNegative() ? '-' : '';

        return $sign.$grouped.($fraction !== null ? $decimal.$fraction : '').' '.$this->currency;
    }

    /**
     * @return array{amount: string, currency: string}
     */
    public function jsonSerialize(): array
    {
        return ['amount' => $this->toDecimal(), 'currency' => $this->currency];
    }

    private function assertSameCurrency(self $other): void
    {
        if ($other->currency !== $this->currency) {
            throw new InvalidArgumentException("Cannot combine {$this->currency} with {$other->currency}.");
        }
    }
}
