<?php

namespace App\Services\Bookings;

use App\Services\Pricing\TaxBreakdown;
use App\Support\Money\Money;

/**
 * The priced result for a set of booking rooms: nights and amounts per room, taxes, totals,
 * warnings (restrictions staff may accept) and errors (no availability: never accepted).
 */
final class Quote
{
    /**
     * @param  list<array{room_type_id: int, rate_plan_id: int, arrival: string, departure: string, adults: int, children: int, infants: int, nights: list<array{date: string, price: Money, adults: int}>, amount: Money, taxes: TaxBreakdown, warnings: list<array{code: string, params: array<string, mixed>}>}>  $rooms
     * @param  list<array{code: string, params: array<string, mixed>}>  $errors
     */
    public function __construct(
        public readonly array $rooms,
        public readonly array $errors,
        public readonly string $currency,
    ) {}

    public function isBookable(): bool
    {
        return $this->errors === [];
    }

    public function amount(): Money
    {
        return Money::sum(array_map(fn (array $room): Money => $room['amount'], $this->rooms), $this->currency);
    }

    public function addedTaxes(): Money
    {
        return Money::sum(array_map(fn (array $room): Money => $room['taxes']->addedTotal(), $this->rooms), $this->currency);
    }

    public function includedTaxes(): Money
    {
        return Money::sum(array_map(fn (array $room): Money => $room['taxes']->includedTotal(), $this->rooms), $this->currency);
    }

    /**
     * What the guest pays: room amounts plus taxes added on top.
     */
    public function total(): Money
    {
        return $this->amount()->plus($this->addedTaxes());
    }

    /**
     * @return array<string, mixed> the quote as the booking form shows it (amounts as strings)
     */
    public function toArray(): array
    {
        return [
            'currency' => $this->currency,
            'bookable' => $this->isBookable(),
            'errors' => $this->errors,
            'amount' => $this->amount()->toDecimal(),
            'included_taxes' => $this->includedTaxes()->toDecimal(),
            'added_taxes' => $this->addedTaxes()->toDecimal(),
            'total' => $this->total()->toDecimal(),
            'rooms' => array_map(fn (array $room): array => [
                'room_type_id' => $room['room_type_id'],
                'rate_plan_id' => $room['rate_plan_id'],
                'arrival' => $room['arrival'],
                'departure' => $room['departure'],
                'adults' => $room['adults'],
                'children' => $room['children'],
                'nights' => array_map(fn (array $night): array => ['date' => $night['date'], 'price' => $night['price']->toDecimal()], $room['nights']),
                'amount' => $room['amount']->toDecimal(),
                'taxes' => $room['taxes']->toArray(),
                'warnings' => $room['warnings'],
            ], $this->rooms),
        ];
    }
}
