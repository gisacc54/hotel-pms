<?php

namespace App\Models;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\PaymentCollect;
use App\Enums\PaymentStatus;
use App\Models\Concerns\BelongsToHotel;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A booking (FR-4.1–4.14): a PMS number, a source, a guest in charge, one or more rooms with their
 * nights, and its lifecycle. Written only by the booking services, which log each change as its
 * own event (created, modified, cancelled, checked in…). Never deleted (rule 6). OTA bookings
 * (source ota, Channex from M5) cannot have their dates, rooms or prices changed here (FR-4.9).
 */
#[Fillable(['source', 'arrival_time', 'notes'])]
#[DateFormat('Y-m-d H:i:sP')]
class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use BelongsToHotel, HasFactory;

    /**
     * The generated `stay` daterange column is database-only.
     *
     * @var list<string>
     */
    protected $hidden = ['stay'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'guest_id' => 'integer',
            'source' => BookingSource::class,
            'status' => BookingStatus::class,
            'arrival' => 'date:Y-m-d',
            'departure' => 'date:Y-m-d',
            'adults' => 'integer',
            'children' => 'integer',
            'infants' => 'integer',
            'total_amount' => 'decimal:2',
            'payment_collect' => PaymentCollect::class,
            'payment_status' => PaymentStatus::class,
            'cancellation_fee' => 'decimal:2',
            'confirmation_sent_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'no_show_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Guest, $this>
     */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    /**
     * @return HasMany<BookingRoom, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(BookingRoom::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<BookingRoomNight, $this>
     */
    public function nights(): HasMany
    {
        return $this->hasMany(BookingRoomNight::class)->orderBy('date');
    }

    /**
     * @return HasMany<BookingGuest, $this>
     */
    public function additionalGuests(): HasMany
    {
        return $this->hasMany(BookingGuest::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isOta(): bool
    {
        return $this->source === BookingSource::Ota;
    }

    public function nightsCount(): int
    {
        return (int) $this->arrival->diffInDays($this->departure);
    }

    public function activityLabel(): string
    {
        return $this->number;
    }
}
