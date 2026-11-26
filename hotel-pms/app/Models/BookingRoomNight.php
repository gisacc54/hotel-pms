<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A night sold (FR-4.6): the room type and rate plan it was sold as, the adults it was priced
 * for, its price and the taxes it was priced with (FR-7.1: the bill's room charge for the night).
 * Availability counts these (rule 1). Replaced when the booking changes.
 */
#[DateFormat('Y-m-d H:i:sP')]
class BookingRoomNight extends Model
{
    use BelongsToHotel;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'booking_id' => 'integer',
            'booking_room_id' => 'integer',
            'room_type_id' => 'integer',
            'rate_plan_id' => 'integer',
            'date' => 'date:Y-m-d',
            'adults' => 'integer',
            'price' => 'decimal:2',
            'tax_included' => 'decimal:2',
            'tax_added' => 'decimal:2',
            'taxes' => 'array',
        ];
    }

    /**
     * @return BelongsTo<BookingRoom, $this>
     */
    public function bookingRoom(): BelongsTo
    {
        return $this->belongsTo(BookingRoom::class);
    }
}
