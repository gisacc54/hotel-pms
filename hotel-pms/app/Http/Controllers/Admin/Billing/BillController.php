<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Enums\BookingRoomStatus;
use App\Enums\InvoiceType;
use App\Enums\OtaPayoutKind;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\Extra;
use App\Models\Invoice;
use App\Models\OtaPayout;
use App\Models\PaymentMethod;
use App\Services\Billing\FolioStatement;
use App\Services\Billing\FolioStatements;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\OtaPayoutService;
use App\Services\Pricing\ExtraCalculator;
use App\Support\Hotel\CurrentHotel;
use App\Support\Hotel\HotelClock;
use App\Support\Money\Money;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A booking's bills (FR-7.1–7.14): charges, taxes, payments, balance, invoices and, for bookings an
 * OTA collected, the payout. Seen with bookings.view; each action needs its own permission.
 */
class BillController extends Controller
{
    public function show(
        Request $request,
        Booking $booking,
        FolioStatements $statements,
        InvoiceService $invoices,
        OtaPayoutService $payouts,
        ExtraCalculator $extras,
        CurrentHotel $currentHotel,
        HotelClock $clock,
    ): Response {
        $booking->load(['guest', 'rooms.roomType:id,name,code']);
        $user = $request->user();
        $hotel = $currentHotel->hotel();
        $currency = $booking->currency;
        $bills = $statements->forBooking($booking);
        $documents = Invoice::query()->where('booking_id', $booking->id)->with('issuer:id,name')->orderBy('id')->get();
        $creditedBy = $documents->whereNotNull('credit_for_id')->pluck('number', 'credit_for_id');
        $sum = fn (callable $value): string => Money::sum(array_map($value, $bills), $currency)->toDecimal();
        $persons = $booking->adults + $booking->children;
        $billable = $booking->status->holdsRooms() || $booking->status->value === 'checked_out';

        return Inertia::render('Bookings/Bill', [
            'booking' => [
                ...$booking->only(['id', 'number', 'currency', 'ota_name', 'ota_reservation_code', 'adults', 'children']),
                'status' => $booking->status->value,
                'source' => $booking->source->value,
                'is_ota' => $booking->isOta(),
                'prepaid_by_ota' => $booking->isPrepaidByOta(),
                'payment_status' => $booking->payment_status->value,
                'payment_collect' => $booking->payment_collect->value,
                'ota_commission' => $booking->ota_commission,
                'arrival' => $booking->arrival->toDateString(),
                'departure' => $booking->departure->toDateString(),
                'nights' => $booking->nightsCount(),
                'vcc_charged' => $booking->payments()->where('is_vcc', true)->where('kind', 'payment')
                    ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('payments AS r')->whereColumn('r.parent_id', 'payments.id')->where('r.kind', 'reversal'))
                    ->exists(),
            ],
            'guest' => ['id' => $booking->guest->id, 'name' => $booking->guest->fullName(), 'email' => $booking->guest->email],
            'bills' => array_map(function (FolioStatement $statement) use ($booking, $invoices, $documents, $creditedBy): array {
                $folio = $statement->folio;
                $inForce = $invoices->inForce($folio);

                return [
                    'id' => $folio->id,
                    'position' => $folio->position,
                    'bill_to' => [
                        ...$folio->only(['bill_to_name', 'bill_to_company', 'bill_to_tax_number', 'bill_to_address', 'bill_to_email']),
                        'name' => $invoices->billTo($booking, $folio)['name'],
                    ],
                    ...$statement->toArray(),
                    'invoices' => $documents->where('folio_id', $folio->id)->map(fn (Invoice $invoice): array => [
                        'id' => $invoice->id,
                        'type' => $invoice->type->value,
                        'number' => $invoice->number,
                        'business_date' => $invoice->business_date->toDateString(),
                        'total' => (string) $invoice->total,
                        'issued_by' => $invoice->issuer?->name,
                        'credit_for' => $invoice->credit_for_id ? $documents->firstWhere('id', $invoice->credit_for_id)?->number : null,
                        'credited_by' => $creditedBy->get($invoice->id),
                        'email' => $invoice->bill_to['email'] ?? null,
                    ])->values()->all(),
                    'invoice_in_force' => $inForce?->number,
                    'invoice_outdated' => $inForce !== null && ! Money::of($inForce->total, $statement->currency)->equals($statement->total()),
                ];
            }, $bills),
            'totals' => [
                'total' => $sum(fn (FolioStatement $statement): Money => $statement->total()),
                'prepaid' => $sum(fn (FolioStatement $statement): Money => $statement->prepaid()),
                'paid' => $sum(fn (FolioStatement $statement): Money => $statement->paid()),
                'balance' => $sum(fn (FolioStatement $statement): Money => $statement->balance()),
            ],
            'rooms' => $booking->rooms->filter(fn (BookingRoom $room): bool => $room->status === BookingRoomStatus::Active)->map(fn (BookingRoom $room): array => [
                'id' => $room->id,
                'position' => $room->position,
                'type' => $room->roomType?->name,
                'folio_id' => $room->folio_id,
            ])->values()->all(),
            'payout' => $booking->isPrepaidByOta() ? [
                ...array_map(fn (Money $money): string => $money->toDecimal(), $payouts->summary($booking)),
                'rows' => OtaPayout::query()->where('booking_id', $booking->id)->with('recorder:id,name')->orderBy('id')->get()->map(fn (OtaPayout $payout): array => [
                    'id' => $payout->id,
                    'kind' => $payout->kind->value,
                    'amount' => (string) $payout->amount,
                    'received_on' => $payout->received_on->toDateString(),
                    'reference' => $payout->reference,
                    'reason' => $payout->reason,
                    'recorded_by' => $payout->recorder?->name,
                    'reversed' => $payout->kind === OtaPayoutKind::Payout && OtaPayout::query()->where('parent_id', $payout->id)->exists(),
                ])->all(),
            ] : null,
            'options' => [
                'today' => $clock->today()->toDateString(),
                'methods' => PaymentMethod::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'type'])
                    ->map(fn (PaymentMethod $method): array => ['id' => $method->id, 'name' => $method->name, 'type' => $method->type->value])->all(),
                'extras' => Extra::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get()
                    ->map(fn (Extra $extra): array => [
                        'id' => $extra->id,
                        'name' => $extra->name,
                        'pricing_mode' => $extra->pricing_mode->value,
                        'price' => (string) $extra->price,
                        'stay_price' => $extras->charge($extra, $booking->nightsCount(), $persons, $currency)->toDecimal(),
                    ])->all(),
                'currency' => $hotel->currency,
                'second_currency' => $hotel->second_currency,
                'exchange_rate' => $hotel->exchange_rate,
                'discount_limit' => $user->can(Permission::GiveDiscountsAboveLimit) ? null : (string) $hotel->discount_limit_percent,
            ],
            'can' => [
                'record_payments' => $user->can(Permission::RecordPayments),
                'refund' => $user->can(Permission::RefundPayments),
                'reverse' => $user->can(Permission::ReversePayments),
                'post_charges' => $billable && $user->can(Permission::ManageBookings),
                'manage_bills' => $user->can(Permission::ManageBookings),
                'discount' => $billable && $user->can(Permission::GiveDiscounts),
                'invoice' => $user->can(Permission::RecordPayments),
                'credit' => $user->can(Permission::ReversePayments),
                'vcc' => $booking->isOta(),
            ],
            'invoiceTypes' => InvoiceType::options(),
        ]);
    }
}
