<?php

namespace App\Models;

use App\Enums\OtaPayoutKind;
use App\Models\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Money an OTA paid the hotel for a booking it collected (FR-7.14), or a reversal of it.
 * Append-only (rule 6). Written only by OtaPayoutService.
 */
#[DateFormat('Y-m-d H:i:sP')]
class OtaPayout extends Model
{
    use BelongsToHotel;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'booking_id' => 'integer',
            'parent_id' => 'integer',
            'kind' => OtaPayoutKind::class,
            'amount' => 'decimal:2',
            'received_on' => 'date:Y-m-d',
            'recorded_by' => 'integer',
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
     * @return HasOne<OtaPayout, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'parent_id')->where('kind', OtaPayoutKind::Reversal->value);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
