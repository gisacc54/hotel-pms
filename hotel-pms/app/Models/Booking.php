<?php

namespace App\Models;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\PaymentCollect;
use App\Enums\PaymentStatus;
use App\Models\Concerns\BelongsToHotel;
use App\Services\Billing\PaymentStatusSync;
use App\Support\Hotel\CurrentHotel;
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
 *
 * Billing (M4): every booking gets its main bill when it is created, and its payment_status is
 * recalculated whenever a change can alter what the guest owes (BILLING_ATTRIBUTES), whichever
 * service made it; payments, extras and discounts recalculate it themselves.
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
     * Attributes whose change can alter the bill or its payment status.
     *
     * @var list<string>
     */
    public const BILLING_ATTRIBUTES = [
        'status', 'total_amount', 'cancellation_fee', 'payment_collect', 'ota_commission', 'arrival', 'departure', 'adults', 'children',
    ];

    protected static function booted(): void
    {
        static::created(function (Booking $booking): void {
            app(CurrentHotel::class)->run((int) $booking->hotel_id, function () use ($booking): void {
                (new Folio)->forceFill(['booking_id' => $booking->id, 'position' => 1])->save();
            });
        });

        static::saved(function (Booking $booking): void {
            if ($booking->wasRecentlyCreated || $booking->wasChanged(self::BILLING_ATTRIBUTES)) {
                app(PaymentStatusSync::class)->sync($booking);
            }
        });
    }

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
            'ota_commission' => 'decimal:2',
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
     * The bills, main bill first (FR-7.1, FR-7.12).
     *
     * @return HasMany<Folio, $this>
     */
    public function folios(): HasMany
    {
        return $this->hasMany(Folio::class)->orderBy('position');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return HasMany<FolioLine, $this>
     */
    public function folioLines(): HasMany
    {
        return $this->hasMany(FolioLine::class)->orderBy('service_date')->orderBy('id');
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return HasMany<OtaPayout, $this>
     */
    public function otaPayouts(): HasMany
    {
        return $this->hasMany(OtaPayout::class)->orderBy('received_on')->orderBy('id');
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

    /**
     * The OTA collected the guest's payment (prepaid): room charges are settled by the OTA, which
     * pays the hotel out later (FR-7.5, FR-7.14).
     */
    public function isPrepaidByOta(): bool
    {
        return $this->payment_collect === PaymentCollect::Ota;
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
