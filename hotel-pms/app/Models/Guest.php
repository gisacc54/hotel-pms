<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHotel;
use App\Models\Concerns\LogsActivity;
use Database\Factories\GuestFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A guest profile (FR-6.1). A merged profile (FR-6.4) stays for history but is hidden from lists
 * and searches (active()). phone_digits is kept in step with phone for duplicate checks.
 */
#[Fillable(['first_name', 'last_name', 'email', 'phone', 'nationality', 'country_code', 'address', 'city', 'date_of_birth'])]
#[DateFormat('Y-m-d H:i:sP')]
class Guest extends Model
{
    /** @use HasFactory<GuestFactory> */
    use BelongsToHotel, HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date:Y-m-d',
            'merged_into_guest_id' => 'integer',
            'merged_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Guest $guest): void {
            $digits = preg_replace('/\D+/', '', (string) $guest->phone);
            $guest->phone_digits = $digits === '' ? null : $digits;
        });
    }

    /**
     * Profiles still in use (not merged into another one).
     *
     * @param  Builder<Guest>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('merged_into_guest_id');
    }

    /**
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * @return HasMany<GuestDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(GuestDocument::class);
    }

    /**
     * @return BelongsTo<Guest, $this>
     */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_guest_id');
    }

    public function fullName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    /**
     * @return list<string>
     */
    public function activityExcluded(): array
    {
        return ['phone_digits', 'created_by'];
    }

    public function activityLabel(): string
    {
        return $this->fullName();
    }
}
