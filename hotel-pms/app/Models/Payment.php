<?php

namespace App\Models;

use App\Enums\PaymentKind;
use App\Enums\PaymentMethodType;
use App\Models\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A row of a bill's payment ledger (FR-7.3, FR-7.4, FR-7.9, FR-7.11, FR-7.13): a payment, a refund
 * against a payment, or a reversal that cancels one of them. Append-only (rule 6). Amounts are in
 * the currency received; hotel_amount is the same value in the main currency. Written only by
 * PaymentService.
 */
#[DateFormat('Y-m-d H:i:sP')]
class Payment extends Model
{
    use BelongsToHotel;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'booking_id' => 'integer',
            'folio_id' => 'integer',
            'parent_id' => 'integer',
            'payment_method_id' => 'integer',
            'kind' => PaymentKind::class,
            'method_type' => PaymentMethodType::class,
            'amount' => 'decimal:2',
            'exchange_rate' => 'decimal:6',
            'hotel_amount' => 'decimal:2',
            'is_deposit' => 'boolean',
            'is_vcc' => 'boolean',
            'business_date' => 'date:Y-m-d',
            'received_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * @return BelongsTo<Folio, $this>
     */
    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class);
    }

    /**
     * The payment a refund or reversal belongs to.
     *
     * @return BelongsTo<Payment, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasOne<Payment, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'parent_id')->where('kind', PaymentKind::Reversal->value);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->where('kind', PaymentKind::Refund->value);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
