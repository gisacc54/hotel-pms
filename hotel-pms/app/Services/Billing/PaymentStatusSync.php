<?php

namespace App\Services\Billing;

use App\Enums\BookingStatus;
use App\Enums\PaymentKind;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Support\Hotel\CurrentHotel;
use App\Support\Money\Money;

/**
 * Keeps a booking's payment status (PRD §10) in step with its bills:
 *
 * - Prepaid via OTA: the OTA collected the guest's payment;
 * - Unpaid: nothing paid (Refunded when everything paid was given back);
 * - Paid: payments cover what is due;
 * - Deposit paid: part paid before check-in; Partly paid: part paid after.
 */
final class PaymentStatusSync
{
    public function __construct(
        private readonly FolioStatements $statements,
        private readonly CurrentHotel $currentHotel,
    ) {}

    public function sync(Booking $booking): PaymentStatus
    {
        return $this->currentHotel->run((int) $booking->hotel_id, function () use ($booking): PaymentStatus {
            $status = $this->statusFor($booking, $this->statements->forBooking($booking));

            if ($booking->payment_status !== $status) {
                Booking::query()->whereKey($booking->getKey())->update(['payment_status' => $status->value]);
            }

            $booking->setAttribute('payment_status', $status);
            $booking->syncOriginalAttribute('payment_status');

            return $status;
        });
    }

    /**
     * @param  list<FolioStatement>  $statements
     */
    public function statusFor(Booking $booking, array $statements): PaymentStatus
    {
        if ($booking->isPrepaidByOta()) {
            return PaymentStatus::PrepaidViaOta;
        }

        $currency = $booking->currency;
        $due = Money::sum(array_map(fn (FolioStatement $statement): Money => $statement->total()->minus($statement->prepaid()), $statements), $currency);
        $paid = Money::sum(array_map(fn (FolioStatement $statement): Money => $statement->paid(), $statements), $currency);

        if (! $paid->isPositive()) {
            return $this->hasRefunds($statements) ? PaymentStatus::Refunded : PaymentStatus::Unpaid;
        }

        if ($paid->compareTo($due) >= 0) {
            return PaymentStatus::Paid;
        }

        return $booking->status === BookingStatus::Confirmed ? PaymentStatus::DepositPaid : PaymentStatus::PartlyPaid;
    }

    /**
     * @param  list<FolioStatement>  $statements
     */
    private function hasRefunds(array $statements): bool
    {
        foreach ($statements as $statement) {
            $reversed = $statement->reversedIds();

            foreach ($statement->payments as $payment) {
                if ($payment->kind === PaymentKind::Refund && ! isset($reversed[$payment->id])) {
                    return true;
                }
            }
        }

        return false;
    }
}
