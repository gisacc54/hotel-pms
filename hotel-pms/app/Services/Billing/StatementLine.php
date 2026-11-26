<?php

namespace App\Services\Billing;

use App\Support\Money\Money;

/**
 * One line of a bill (FR-7.1): consecutive nights of a room at one price, an extra, a discount, a
 * correction of one of those, or a cancellation / no-show fee. `amount` is the price as sold
 * (taxes included in the price inside it); `taxAdded` is charged on top.
 */
final class StatementLine
{
    public const ROOM = 'room';

    public const EXTRA = 'extra';

    public const DISCOUNT = 'discount';

    public const FEE = 'fee';

    /**
     * @param  list<array{tax_id: int, name: string, inclusive: bool, amount: string}>  $taxes
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $date,
        public readonly ?string $until,
        public readonly string $description,
        public readonly int $quantity,
        public readonly Money $unitPrice,
        public readonly Money $amount,
        public readonly Money $taxIncluded,
        public readonly Money $taxAdded,
        public readonly array $taxes,
        public readonly ?int $lineId = null,
        public readonly ?int $reversesId = null,
        public readonly bool $reversed = false,
        public readonly ?string $reason = null,
        public readonly ?string $postedBy = null,
        public readonly ?string $postedAt = null,
    ) {}

    /**
     * What the line costs the guest: the price plus the taxes added on top.
     */
    public function total(): Money
    {
        return $this->amount->plus($this->taxAdded);
    }

    public function isCorrection(): bool
    {
        return $this->reversesId !== null;
    }

    /**
     * A line that was corrected, or the correction itself: together they come to nothing, so
     * invoices leave them out.
     */
    public function isCancelledOut(): bool
    {
        return $this->reversed || $this->isCorrection();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind,
            'line_id' => $this->lineId,
            'date' => $this->date,
            'until' => $this->until,
            'description' => $this->description,
            'quantity' => $this->quantity,
            'unit_price' => $this->unitPrice->toDecimal(),
            'amount' => $this->amount->toDecimal(),
            'tax_included' => $this->taxIncluded->toDecimal(),
            'tax_added' => $this->taxAdded->toDecimal(),
            'total' => $this->total()->toDecimal(),
            'taxes' => $this->taxes,
            'reverses_id' => $this->reversesId,
            'reversed' => $this->reversed,
            'reason' => $this->reason,
            'posted_by' => $this->postedBy,
            'posted_at' => $this->postedAt,
        ];
    }
}
