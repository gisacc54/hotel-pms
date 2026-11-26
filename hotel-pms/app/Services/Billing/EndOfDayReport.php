<?php

namespace App\Services\Billing;

use App\Enums\PaymentKind;
use App\Models\Payment;
use App\Support\Hotel\CurrentHotel;
use App\Support\Money\Money;
use Illuminate\Support\Collection;

/**
 * The end-of-day report (FR-9.4): every payment, refund and reversal entered on a hotel date, with
 * totals by payment method and currency (what should be in each drawer or account) and by staff
 * member. A correction counts on the day it was entered, so earlier days never change.
 */
final class EndOfDayReport
{
    public function __construct(private readonly CurrentHotel $currentHotel) {}

    /**
     * @return array{date: string, currency: string, totals: array<string, string>, methods: list<array<string, mixed>>, staff: list<array<string, mixed>>, rows: list<array<string, mixed>>}
     */
    public function for(string $date): array
    {
        $currency = $this->currentHotel->hotel()->currency;
        $rows = Payment::query()
            ->where('business_date', $date)
            ->with(['receiver:id,name', 'booking:id,number,guest_id', 'booking.guest:id,first_name,last_name'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return [
            'date' => $date,
            'currency' => $currency,
            'totals' => [
                'received' => $this->hotelSum($rows->where('kind', PaymentKind::Payment), $currency)->toDecimal(),
                'refunded' => $this->hotelSum($rows->where('kind', PaymentKind::Refund), $currency)->toDecimal(),
                'reversed' => $this->hotelSum($rows->where('kind', PaymentKind::Reversal), $currency)->toDecimal(),
                'net' => $this->hotelSum($rows, $currency)->toDecimal(),
            ],
            'methods' => $rows->groupBy(fn (Payment $row): string => $row->method_name.'|'.$row->currency)->map(fn (Collection $group): array => [
                'method' => $group->first()->method_name,
                'type' => $group->first()->method_type->value,
                'currency' => $group->first()->currency,
                'count' => $group->where('kind', PaymentKind::Payment)->count(),
                'received' => $this->sum($group->where('kind', PaymentKind::Payment), $group->first()->currency)->toDecimal(),
                'refunded' => $this->sum($group->where('kind', PaymentKind::Refund), $group->first()->currency)->toDecimal(),
                'reversed' => $this->sum($group->where('kind', PaymentKind::Reversal), $group->first()->currency)->toDecimal(),
                'net' => $this->sum($group, $group->first()->currency)->toDecimal(),
                'net_main' => $this->hotelSum($group, $currency)->toDecimal(),
            ])->sortBy('method')->values()->all(),
            'staff' => $rows->groupBy(fn (Payment $row): string => (string) $row->received_by)->map(fn (Collection $group): array => [
                'name' => $group->first()->receiver?->name,
                'count' => $group->count(),
                'net' => $this->hotelSum($group, $currency)->toDecimal(),
            ])->sortBy('name')->values()->all(),
            'rows' => $rows->map(fn (Payment $row): array => [
                'id' => $row->id,
                'time' => $row->created_at?->toIso8601String(),
                'kind' => $row->kind->value,
                'receipt_number' => $row->receipt_number,
                'booking_id' => $row->booking_id,
                'booking' => $row->booking?->number,
                'guest' => $row->booking?->guest?->fullName(),
                'method' => $row->method_name,
                'currency' => $row->currency,
                'amount' => (string) $row->amount,
                'hotel_amount' => (string) $row->hotel_amount,
                'reference' => $row->reference,
                'reason' => $row->reason,
                'staff' => $row->receiver?->name,
            ])->all(),
        ];
    }

    /**
     * @param  Collection<int, Payment>  $rows
     */
    private function sum(Collection $rows, string $currency): Money
    {
        return Money::sum($rows->map(fn (Payment $row): Money => Money::of($row->amount, $currency))->values()->all(), $currency);
    }

    /**
     * @param  Collection<int, Payment>  $rows
     */
    private function hotelSum(Collection $rows, string $currency): Money
    {
        return Money::sum($rows->map(fn (Payment $row): Money => Money::of($row->hotel_amount, $currency))->values()->all(), $currency);
    }
}
