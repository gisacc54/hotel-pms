<?php

namespace App\Services;

use App\Events\HotelProfileChanged;
use App\Events\RatesChanged;
use App\Models\Hotel;
use App\Models\RatePlan;
use App\Support\Hotel\CurrentHotel;
use App\Support\Hotel\HotelClock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Updates the current hotel's profile and settings (FR-2.1, FR-1.6). Every change runs in a
 * transaction, is written to the activity log (LogsActivity) and dispatches HotelProfileChanged.
 */
final class HotelProfileService
{
    public function __construct(private readonly CurrentHotel $currentHotel) {}

    /**
     * @param  array<string, mixed>  $attributes  validated fillable attributes
     */
    public function update(array $attributes): Hotel
    {
        return DB::transaction(function () use ($attributes): Hotel {
            $hotel = $this->currentHotel->hotel();
            $hotel->fill($attributes);
            $changed = array_keys($hotel->getDirty());
            $hotel->save();

            if ($changed !== []) {
                HotelProfileChanged::dispatch($hotel, $changed);
            }

            // Weekend prices now apply to other nights: every plan is re-priced (FR-2.5).
            if (in_array('weekend_nights', $changed, true)) {
                $clock = app(HotelClock::class);

                RatesChanged::dispatch(
                    $hotel->id,
                    RatePlan::query()->pluck('id')->all(),
                    $clock->today()->toDateString(),
                    $clock->horizonEnd()->toDateString(),
                    'weekend_nights',
                );
            }

            return $hotel;
        });
    }

    /**
     * Stores the new logo under a hashed name (so browsers never show a stale one) and removes
     * the previous file only after the database change has committed.
     */
    public function replaceLogo(UploadedFile $file): Hotel
    {
        $hotel = $this->currentHotel->hotel();
        $path = $file->store("hotels/{$hotel->getKey()}", 'public');

        try {
            return $this->setLogoPath($path);
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($path);

            throw $e;
        }
    }

    public function removeLogo(): Hotel
    {
        return $this->setLogoPath(null);
    }

    private function setLogoPath(?string $path): Hotel
    {
        return DB::transaction(function () use ($path): Hotel {
            $hotel = $this->currentHotel->hotel();
            $previous = $hotel->logo_path;

            $hotel->logo_path = $path;
            $hotel->save();

            if ($previous !== $path) {
                HotelProfileChanged::dispatch($hotel, ['logo_path']);
            }

            if ($previous !== null && $previous !== $path) {
                DB::afterCommit(fn () => Storage::disk('public')->delete($previous));
            }

            return $hotel;
        });
    }
}
