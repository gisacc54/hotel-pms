<?php

namespace App\Models;

use App\Enums\BookingRoomStatus;
use App\Models\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One room of a booking (FR-4.13): its type and rate plan, its own dates and guests, and the
 * price of its nights. Rooms are held through room_assignments segments (rule 8). Its nights are
 * charged to the bill it is routed to (folio_id; none = the main bill, FR-7.12). Never deleted.
 */
#[DateFormat('Y-m-d H:i:sP')]
class BookingRoom extends Model
{
    use BelongsToHotel;

    /**
     * @var list<string>
     */
    protected $hidden = ['stay'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'booking_id' => 'integer',
            'folio_id' => 'integer',
            'position' => 'integer',
            'room_type_id' => 'integer',
            'rate_plan_id' => 'integer',
            'arrival' => 'date:Y-m-d',
            'departure' => 'date:Y-m-d',
            'adults' => 'integer',
            'children' => 'integer',
            'infants' => 'integer',
            'guest_names' => 'array',
            'amount' => 'decimal:2',
            'status' => BookingRoomStatus::class,
            'meta' => 'array',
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
     * The bill its nights are charged to, when not the main bill.
     *
     * @return BelongsTo<Folio, $this>
     */
    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class);
    }

    /**
     * @return BelongsTo<RoomType, $this>
     */
    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    /**
     * @return BelongsTo<RatePlan, $this>
     */
    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }

    /**
     * @return HasMany<BookingRoomNight, $this>
     */
    public function nights(): HasMany
    {
        return $this->hasMany(BookingRoomNight::class)->orderBy('date');
    }

    /**
     * Room assignment segments, current and released (history of room moves).
     *
     * @return HasMany<RoomAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(RoomAssignment::class)->orderBy('id');
    }
}
