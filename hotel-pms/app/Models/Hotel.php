<?php

namespace App\Models;

use App\Enums\TaxCalculation;
use App\Models\Concerns\LogsActivity;
use App\Support\Hotel\CurrentHotel;
use Database\Factories\HotelFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The hotel (tenant root, rule 2) and its profile/settings (FR-2.1, FR-1.6), including billing
 * settings (FR-2.13 second currency, FR-2.14 document numbering and footer, FR-7.10 discount limit).
 * logo_path and channex_property_id are never mass-assigned: the logo is uploaded separately and
 * the Channex property is linked only by the M5 connect flow.
 */
#[Fillable([
    'name', 'email', 'phone', 'address', 'city', 'state_region', 'postal_code', 'country_code', 'website',
    'timezone', 'currency', 'locale', 'check_in_time', 'check_out_time', 'tax_number', 'session_timeout_minutes',
    'weekend_nights', 'second_currency', 'exchange_rate', 'invoice_number_format', 'receipt_number_format',
    'credit_note_number_format', 'document_footer', 'discount_limit_percent',
])]
#[DateFormat('Y-m-d H:i:sP')]
class Hotel extends Model
{
    /** @use HasFactory<HotelFactory> */
    use HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'session_timeout_minutes' => 'integer',
            'weekend_nights' => 'array',
            'exchange_rate' => 'decimal:6',
            'discount_limit_percent' => 'decimal:2',
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<RoomType, $this>
     */
    public function roomTypes(): HasMany
    {
        return $this->hasMany(RoomType::class);
    }

    /**
     * Check-in time as "HH:MM" (stored as time).
     */
    protected function checkInTime(): Attribute
    {
        return $this->timeOfDay();
    }

    /**
     * Check-out time as "HH:MM" (stored as time).
     */
    protected function checkOutTime(): Attribute
    {
        return $this->timeOfDay();
    }

    /**
     * Root-relative, so the logo works whatever host or IP the browser used (not APP_URL).
     */
    public function logoUrl(): ?string
    {
        return $this->logo_path ? '/storage/'.ltrim($this->logo_path, '/') : null;
    }

    /**
     * The main currency is fixed once the hotel is linked to Channex (a Channex rate plan's
     * currency cannot change) or once any price is stored in it (rate plans, extras, fixed taxes).
     * M4 adds payments.
     */
    public function currencyIsLocked(): bool
    {
        if ($this->channex_property_id !== null) {
            return true;
        }

        return app(CurrentHotel::class)->run((int) $this->getKey(), fn (): bool => RatePlan::query()->exists()
            || Extra::query()->exists()
            || Tax::query()->where('calculation', TaxCalculation::Fixed)->exists());
    }

    /**
     * The contact fields still empty for the "Hotel profile" setup step (FR-2.1). The dashboard
     * checklist and the settings form both use this, so they always agree.
     *
     * @return list<'address'|'phone'|'email'>
     */
    public function missingProfileFields(): array
    {
        return array_values(array_filter(['address', 'phone', 'email'], fn (string $field): bool => blank($this->{$field})));
    }

    /**
     * ISO weekdays (1 = Monday … 7 = Sunday) of the nights that use weekend prices (FR-2.5).
     *
     * @return list<int>
     */
    public function weekendNights(): array
    {
        return array_values(array_map('intval', $this->weekend_nights ?? [5, 6]));
    }

    public function activityLabel(): string
    {
        return $this->name;
    }

    /**
     * "14:00" in and out; stored as "14:00:00". Re-saving an unchanged time is not a change.
     */
    private function timeOfDay(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): ?string => $value === null ? null : substr($value, 0, 5),
            set: fn (?string $value): ?string => $value === null ? null : (strlen($value) === 5 ? $value.':00' : $value),
        );
    }
}
