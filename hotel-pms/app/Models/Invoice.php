<?php

namespace App\Models;

use App\Enums\InvoiceType;
use App\Models\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An invoice or a credit note (FR-7.8, FR-7.9): a numbered, append-only snapshot of one bill.
 * Written only by InvoiceService.
 */
#[DateFormat('Y-m-d H:i:sP')]
class Invoice extends Model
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
            'credit_for_id' => 'integer',
            'type' => InvoiceType::class,
            'business_date' => 'date:Y-m-d',
            'bill_to' => 'array',
            'seller' => 'array',
            'lines' => 'array',
            'taxes' => 'array',
            'payments' => 'array',
            'net' => 'decimal:2',
            'tax_included' => 'decimal:2',
            'tax_added' => 'decimal:2',
            'total' => 'decimal:2',
            'paid' => 'decimal:2',
            'balance' => 'decimal:2',
            'issued_by' => 'integer',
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
     * The invoice a credit note cancels.
     *
     * @return BelongsTo<Invoice, $this>
     */
    public function creditFor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'credit_for_id');
    }

    /**
     * The credit note that cancels this invoice, if any.
     *
     * @return HasOne<Invoice, $this>
     */
    public function creditNote(): HasOne
    {
        return $this->hasOne(self::class, 'credit_for_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function isCreditNote(): bool
    {
        return $this->type === InvoiceType::CreditNote;
    }
}
