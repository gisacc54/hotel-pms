<?php

namespace App\Services\Guests;

use App\Models\Booking;
use App\Models\BookingGuest;
use App\Models\Guest;
use App\Models\GuestDocument;
use App\Models\User;
use App\Support\Activity\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guest profiles (FR-6.1, FR-6.3, FR-6.4): create and update (logged by LogsActivity), search,
 * possible duplicates by email, phone or ID number, and merging a duplicate into the profile
 * that is kept (bookings and documents move; the merged profile stays for history).
 */
final class GuestService
{
    private const FIELDS = ['first_name', 'last_name', 'email', 'phone', 'nationality', 'country_code', 'address', 'city', 'date_of_birth'];

    /**
     * Fewer digits than this is not a reliable phone number to match on. Duplicates compare the
     * last nine digits, so "+255 712 345 678" and "0712 345 678" match.
     */
    private const MIN_PHONE_DIGITS = 7;

    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $actor): Guest
    {
        return DB::transaction(function () use ($data, $actor): Guest {
            $guest = new Guest(Arr::only($data, self::FIELDS));
            $guest->forceFill(['created_by' => $actor?->id])->save();

            return $guest;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Guest $guest, array $data): Guest
    {
        return DB::transaction(fn (): Guest => tap($guest)->update(Arr::only($data, self::FIELDS)));
    }

    /**
     * Active profiles matching a name, email or phone (the booking form's guest search).
     *
     * @return Builder<Guest>
     */
    public function search(string $term): Builder
    {
        $term = trim($term);
        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
        // "0712 345…" (local) must find "+255 712 345…" (international): ignore the trunk zero.
        $digits = ltrim((string) preg_replace('/\D+/', '', $term), '0');

        return Guest::query()->active()->where(function (Builder $query) use ($like, $digits): void {
            $query->whereRaw("lower(first_name || ' ' || last_name) LIKE ?", [$like])
                ->orWhereLike('email', $like);

            if (strlen($digits) >= 4) {
                $query->orWhere('phone_digits', 'like', '%'.$digits.'%');
            }
        });
    }

    /**
     * Other active profiles that are probably the same person, with why.
     *
     * @return Collection<int, array{guest: Guest, reasons: list<string>}>
     */
    public function duplicatesOf(Guest $guest): Collection
    {
        $hashes = GuestDocument::query()->where('guest_id', $guest->id)->pluck('number_hash')->all();
        $phone = strlen((string) $guest->phone_digits) >= self::MIN_PHONE_DIGITS ? $guest->phone_digits : null;

        $candidates = Guest::query()->active()->whereKeyNot($guest->id)
            ->where(function (Builder $query) use ($guest, $phone, $hashes): void {
                $query->when($guest->email, fn (Builder $query) => $query->orWhere('email', $guest->email))
                    ->when($phone, fn (Builder $query) => $query->orWhereRaw('right(phone_digits, 9) = ?', [substr($phone, -9)]))
                    ->when($hashes !== [], fn (Builder $query) => $query->orWhereIn('id', GuestDocument::query()->whereIn('number_hash', $hashes)->select('guest_id')));
            })
            ->when(! $guest->email && ! $phone && $hashes === [], fn (Builder $query) => $query->whereRaw('false'))
            ->orderBy('last_name')
            ->limit(20)
            ->get();

        $candidateHashes = GuestDocument::query()->whereIn('guest_id', $candidates->modelKeys())->whereIn('number_hash', $hashes)->pluck('guest_id')->all();

        return $candidates->map(fn (Guest $candidate): array => [
            'guest' => $candidate,
            'reasons' => array_values(array_filter([
                $guest->email && mb_strtolower((string) $candidate->email) === mb_strtolower($guest->email) ? 'email' : null,
                $phone && substr((string) $candidate->phone_digits, -9) === substr($phone, -9) ? 'phone' : null,
                in_array($candidate->id, $candidateHashes, true) ? 'document' : null,
            ])),
        ]);
    }

    /**
     * Merge $duplicate into $kept (FR-6.4): bookings, stays and ID documents move to $kept, which
     * also takes over details it is missing; $duplicate stays, marked as merged.
     *
     * @throws ValidationException
     */
    public function merge(Guest $duplicate, Guest $kept, ?User $actor): Guest
    {
        if ($duplicate->is($kept) || $duplicate->merged_into_guest_id !== null || $kept->merged_into_guest_id !== null) {
            throw ValidationException::withMessages(['guest_id' => __('guests.errors.merge_invalid')]);
        }

        return DB::transaction(function () use ($duplicate, $kept, $actor): Guest {
            $moved = [
                'bookings' => Booking::query()->where('guest_id', $duplicate->id)->update(['guest_id' => $kept->id, 'updated_at' => now()]),
                'documents' => GuestDocument::query()->where('guest_id', $duplicate->id)->update(['guest_id' => $kept->id, 'updated_at' => now()]),
            ];

            // A booking that lists both keeps one line for the kept guest.
            BookingGuest::query()->where('guest_id', $duplicate->id)
                ->whereIn('booking_id', BookingGuest::query()->where('guest_id', $kept->id)->select('booking_id'))
                ->delete();
            BookingGuest::query()->where('guest_id', $duplicate->id)->update(['guest_id' => $kept->id, 'updated_at' => now()]);
            Guest::query()->where('merged_into_guest_id', $duplicate->id)->update(['merged_into_guest_id' => $kept->id]);

            foreach (self::FIELDS as $field) {
                if (blank($kept->{$field}) && filled($duplicate->{$field})) {
                    $kept->{$field} = $duplicate->{$field};
                }
            }

            $duplicate->forceFill(['merged_into_guest_id' => $kept->id, 'merged_at' => now()])->saveQuietly();
            $kept->save();

            $this->activity->log('guest.merged', $kept, properties: [
                'merged_guest_id' => $duplicate->id,
                'merged_guest' => $duplicate->fullName(),
                ...$moved,
            ], actor: $actor);

            return $kept;
        });
    }
}
