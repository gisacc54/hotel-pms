<?php

namespace App\Services\Pricing;

use App\Support\Money\Money;

/**
 * The taxes of a charge (FR-2.10): the price as sold, the net amount without included taxes,
 * every tax line, and what the guest pays (price + added taxes). Totals are sums of rounded lines.
 */
final class TaxBreakdown
{
    /**
     * @param  list<TaxLine>  $lines
     */
    public function __construct(
        public readonly Money $price,
        public readonly Money $net,
        public readonly array $lines,
    ) {}

    public function includedTotal(): Money
    {
        return Money::sum(array_map(fn (TaxLine $line): Money => $line->amount, array_values(array_filter($this->lines, fn (TaxLine $line): bool => $line->inclusive))), $this->price->currency);
    }

    public function addedTotal(): Money
    {
        return Money::sum(array_map(fn (TaxLine $line): Money => $line->amount, array_values(array_filter($this->lines, fn (TaxLine $line): bool => ! $line->inclusive))), $this->price->currency);
    }

    /**
     * What the guest pays: the price plus the taxes added on top.
     */
    public function total(): Money
    {
        return $this->price->plus($this->addedTotal());
    }

    /**
     * @return array{price: string, net: string, included: string, added: string, total: string, lines: list<array{tax_id: int, name: string, inclusive: bool, amount: string}>}
     */
    public function toArray(): array
    {
        return [
            'price' => $this->price->toDecimal(),
            'net' => $this->net->toDecimal(),
            'included' => $this->includedTotal()->toDecimal(),
            'added' => $this->addedTotal()->toDecimal(),
            'total' => $this->total()->toDecimal(),
            'lines' => array_map(fn (TaxLine $line): array => [
                'tax_id' => $line->taxId,
                'name' => $line->name,
                'inclusive' => $line->inclusive,
                'amount' => $line->amount->toDecimal(),
            ], $this->lines),
        ];
    }
}
