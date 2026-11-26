<?php

namespace App\Models;

use App\Enums\FolioLineType;
use App\Models\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An extra or a discount posted to a bill (FR-7.2, FR-7.10), with the taxes it was charged with.
 * Append-only (rule 6): a correction is a reversing line (reverses_id) with the negated amounts
 * and a reason. Written only by ChargeService.
 */
#[DateFormat('Y-m-d H:i:sP')]
class FolioLine extends Model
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
            'extra_id' => 'integer',
            'reverses_id' => 'integer',
            'type' => FolioLineType::class,
            'service_date' => 'date:Y-m-d',
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'amount' => 'decimal:2',
            'tax_included' => 'decimal:2',
            'tax_added' => 'decimal:2',
            'taxes' => 'array',
            'discount_percent' => 'decimal:2',
            'created_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Folio, $this>
     */
    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class);
    }

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * The line this one corrects.
     *
     * @return BelongsTo<FolioLine, $this>
     */
    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    /**
     * The line that corrects this one, if any.
     *
     * @return HasOne<FolioLine, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
