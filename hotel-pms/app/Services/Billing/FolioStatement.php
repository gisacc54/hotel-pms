<?php

namespace App\Services\Billing;

use App\Enums\PaymentKind;
use App\Models\Folio;
use App\Models\Payment;
use App\Support\Money\Money;

/**
 * One bill as it stands (FR-7.1, FR-7.4): its lines, taxes, payments and balance. Totals are sums
 * of rounded lines (CLAUDE.md rule 3).
 *
 * - charges: the lines' prices as sold (taxes included in prices inside them);
 * - total: charges plus the taxes added on top — what the bill comes to;
 * - prepaid: the room charges an OTA collected from the guest (FR-7.5);
 * - paid: payments less refunds and reversals, in the main currency;
 * - balance: total − prepaid − paid; negative is money owed back to the guest.
 */
final class FolioStatement
{
    /**
     * @param  list<StatementLine>  $lines  oldest first
     * @param  list<Payment>  $payments  this bill's ledger, oldest first
     */
    public function __construct(
        public readonly Folio $folio,
        public readonly string $currency,
        public readonly array $lines,
        public readonly array $payments,
        public readonly bool $prepaidByOta,
    ) {}

    public function charges(): Money
    {
        return $this->sum(fn (StatementLine $line): Money => $line->amount);
    }

    public function taxIncluded(): Money
    {
        return $this->sum(fn (StatementLine $line): Money => $line->taxIncluded);
    }

    public function taxAdded(): Money
    {
        return $this->sum(fn (StatementLine $line): Money => $line->taxAdded);
    }

    public function total(): Money
    {
        return $this->charges()->plus($this->taxAdded());
    }

    /**
     * The charges without any tax.
     */
    public function net(): Money
    {
        return $this->charges()->minus($this->taxIncluded());
    }

    /**
     * Room nights with their taxes.
     */
    public function roomCharges(): Money
    {
        return $this->sum(fn (StatementLine $line): Money => $line->total(), StatementLine::ROOM);
    }

    public function prepaid(): Money
    {
        return $this->prepaidByOta ? $this->roomCharges() : Money::zero($this->currency);
    }

    public function paid(): Money
    {
        return Money::sum(array_map(fn (Payment $payment): Money => Money::of($payment->hotel_amount, $this->currency), $this->payments), $this->currency);
    }

    public function balance(): Money
    {
        return $this->total()->minus($this->prepaid())->minus($this->paid());
    }

    /**
     * What discounts are taken from: the charges other than discounts.
     */
    public function discountBase(): Money
    {
        return Money::sum(
            array_map(fn (StatementLine $line): Money => $line->amount, array_values(array_filter($this->lines, fn (StatementLine $line): bool => $line->kind !== StatementLine::DISCOUNT))),
            $this->currency,
        );
    }

    /**
     * Discounts given on this bill, as a positive amount.
     */
    public function discountsGiven(): Money
    {
        return Money::zero($this->currency)->minus($this->sum(fn (StatementLine $line): Money => $line->amount, StatementLine::DISCOUNT));
    }

    /**
     * Lines that still count: corrected lines and their corrections cancel out.
     *
     * @return list<StatementLine>
     */
    public function standingLines(): array
    {
        return array_values(array_filter($this->lines, fn (StatementLine $line): bool => ! $line->isCancelledOut()));
    }

    /**
     * Each tax over the whole bill, in the order the taxes were first charged; zero totals left out.
     *
     * @return list<array{tax_id: int, name: string, inclusive: bool, amount: Money}>
     */
    public function taxSummary(): array
    {
        $taxes = [];

        foreach ($this->lines as $line) {
            foreach ($line->taxes as $tax) {
                $key = $tax['tax_id'].($tax['inclusive'] ? '-in' : '-add');
                $taxes[$key] ??= ['tax_id' => (int) $tax['tax_id'], 'name' => $tax['name'], 'inclusive' => (bool) $tax['inclusive'], 'amount' => Money::zero($this->currency)];
                $taxes[$key]['amount'] = $taxes[$key]['amount']->plus(Money::of($tax['amount'], $this->currency));
            }
        }

        return array_values(array_filter($taxes, fn (array $tax): bool => ! $tax['amount']->isZero()));
    }

    /**
     * Payments (kind payment) that a reversal cancelled, by id.
     *
     * @return array<int, true>
     */
    public function reversedIds(): array
    {
        $ids = [];

        foreach ($this->payments as $payment) {
            if ($payment->kind === PaymentKind::Reversal) {
                $ids[$payment->parent_id] = true;
            }
        }

        return $ids;
    }

    /**
     * What has been refunded of a payment and not reversed since, in the payment's currency.
     */
    public function refundedOf(Payment $payment): Money
    {
        $reversed = $this->reversedIds();

        return Money::zero($payment->currency)->minus(Money::sum(
            array_values(array_map(
                fn (Payment $refund): Money => Money::of($refund->amount, $payment->currency),
                array_filter($this->payments, fn (Payment $row): bool => $row->kind === PaymentKind::Refund && $row->parent_id === $payment->id && ! isset($reversed[$row->id])),
            )),
            $payment->currency,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $reversed = $this->reversedIds();

        return [
            'currency' => $this->currency,
            'lines' => array_map(fn (StatementLine $line): array => $line->toArray(), $this->lines),
            'taxes' => array_map(fn (array $tax): array => [...$tax, 'amount' => $tax['amount']->toDecimal()], $this->taxSummary()),
            'payments' => array_map(function (Payment $payment) use ($reversed): array {
                $refunded = $payment->kind === PaymentKind::Payment ? $this->refundedOf($payment) : null;

                return [
                    'id' => $payment->id,
                    'kind' => $payment->kind->value,
                    'parent_id' => $payment->parent_id,
                    'method' => $payment->method_name,
                    'method_type' => $payment->method_type->value,
                    'currency' => $payment->currency,
                    'amount' => (string) $payment->amount,
                    'exchange_rate' => (string) $payment->exchange_rate,
                    'hotel_amount' => (string) $payment->hotel_amount,
                    'reference' => $payment->reference,
                    'reason' => $payment->reason,
                    'receipt_number' => $payment->receipt_number,
                    'is_deposit' => $payment->is_deposit,
                    'is_vcc' => $payment->is_vcc,
                    'business_date' => $payment->business_date->toDateString(),
                    'created_at' => $payment->created_at?->toIso8601String(),
                    'received_by' => $payment->receiver?->name,
                    'reversed' => isset($reversed[$payment->id]),
                    'refunded' => $refunded?->toDecimal(),
                    'refundable' => $refunded !== null && ! isset($reversed[$payment->id]) ? Money::of($payment->amount, $payment->currency)->minus($refunded)->toDecimal() : null,
                ];
            }, $this->payments),
            'totals' => [
                'charges' => $this->charges()->toDecimal(),
                'net' => $this->net()->toDecimal(),
                'tax_included' => $this->taxIncluded()->toDecimal(),
                'tax_added' => $this->taxAdded()->toDecimal(),
                'total' => $this->total()->toDecimal(),
                'prepaid' => $this->prepaid()->toDecimal(),
                'paid' => $this->paid()->toDecimal(),
                'balance' => $this->balance()->toDecimal(),
                'discount_base' => $this->discountBase()->toDecimal(),
                'discounts' => $this->discountsGiven()->toDecimal(),
            ],
        ];
    }

    /**
     * @param  callable(StatementLine): Money  $value
     */
    private function sum(callable $value, ?string $kind = null): Money
    {
        $lines = $kind === null ? $this->lines : array_values(array_filter($this->lines, fn (StatementLine $line): bool => $line->kind === $kind));

        return Money::sum(array_map($value, $lines), $this->currency);
    }
}
