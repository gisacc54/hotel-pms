<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * A bill of a booking (FR-7.1, FR-7.12). The main bill (position 1) exists from the booking's
 * creation and is billed to the guest; more bills can be billed to a company or another guest.
 * Room nights reach a bill through their booking room's routing (none = the main bill); extras,
 * discounts and payments are posted to one bill. Never deleted.
 */
#[Fillable(['bill_to_name', 'bill_to_company', 'bill_to_tax_number', 'bill_to_address', 'bill_to_email'])]
#[DateFormat('Y-m-d H:i:sP')]
class Folio extends Model
{
    use BelongsToHotel;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'booking_id' => 'integer',
            'position' => 'integer',
            'bill_to_company' => 'boolean',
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
     * @return HasMany<FolioLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(FolioLine::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function isMain(): bool
    {
        return $this->position === 1;
    }

    /**
     * A bill of the booking: the one given, or the main bill.
     */
    public static function of(Booking $booking, int|string|null $id = null): self
    {
        return filled($id)
            ? self::query()->where('booking_id', $booking->id)->whereKey((int) $id)->firstOrFail()
            : self::main($booking);
    }

    /**
     * The booking's main bill. Booking::created makes it; a booking written with model events
     * switched off (a seeder, a bulk import) gets it here instead, so a booking always has one.
     */
    public static function main(Booking $booking): self
    {
        $main = self::query()->where('booking_id', $booking->id)->where('position', 1)->first();

        if ($main !== null) {
            return $main;
        }

        DB::table('folios')->insertOrIgnore([
            'hotel_id' => $booking->hotel_id,
            'booking_id' => $booking->id,
            'position' => 1,
            'bill_to_company' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return self::query()->where('booking_id', $booking->id)->where('position', 1)->firstOrFail();
    }
}
