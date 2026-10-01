<?php

namespace App\Http\Controllers\Admin\Guests;

use App\Enums\BookingStatus;
use App\Enums\DocumentType;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Guests\GuestRequest;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\GuestDocument;
use App\Services\Guests\GuestDocumentService;
use App\Services\Guests\GuestService;
use App\Support\Hotel\CurrentHotel;
use App\Support\Intl;
use App\Support\PerPage;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Guest profiles (FR-6.1–6.4): list and profile for everyone who sees bookings (bookings.view);
 * creating and editing with bookings.manage. ID numbers are never sent to the page, only masked.
 */
class GuestController extends Controller
{
    public function __construct(
        private readonly GuestService $guests,
        private readonly GuestDocumentService $documents,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['search', PerPage::KEY]);
        $perPage = PerPage::control($request, 25);
        $search = is_string($filters['search'] ?? null) ? trim($filters['search']) : '';
        $staying = [BookingStatus::Confirmed->value, BookingStatus::CheckedIn->value, BookingStatus::CheckedOut->value];

        $guests = ($search !== '' ? $this->guests->search($search) : Guest::query()->active())
            ->withCount(['bookings as stays_count' => fn (Builder $query) => $query->whereIn('status', $staying)])
            ->withMax(['bookings as last_stay' => fn (Builder $query) => $query->whereIn('status', [BookingStatus::CheckedIn->value, BookingStatus::CheckedOut->value])], 'departure')
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->paginate($perPage['size'])
            ->withQueryString()
            ->through(fn (Guest $guest): array => [
                'id' => $guest->id,
                'name' => $guest->fullName(),
                'email' => $guest->email,
                'phone' => $guest->phone,
                'nationality' => $guest->nationality,
                'stays_count' => $guest->stays_count,
                'last_stay' => $guest->last_stay,
            ]);

        return Inertia::render('Guests/Index', [
            'guests' => $guests,
            'filters' => (object) $filters,
            'perPage' => $perPage,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Guests/Create', $this->options());
    }

    public function store(GuestRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $guest = DB::transaction(function () use ($validated, $request): Guest {
            $guest = $this->guests->create($validated, $request->user());

            if (! empty($validated['document'])) {
                $document = $validated['document'];
                $this->documents->add($guest, DocumentType::from($document['type']), $document['number'], $document['issuing_country'] ?? null, $document['expiry_date'] ?? null, (bool) ($document['verified'] ?? false), $request->user());
            }

            return $guest;
        });

        return redirect()->route('admin.guests.show', $guest)->with('success', __('flash.guest_created', ['name' => $guest->fullName()]));
    }

    public function show(Request $request, Guest $guest, CurrentHotel $currentHotel): Response
    {
        $user = $request->user();
        $bookings = Booking::query()->where('guest_id', $guest->id)->withCount('rooms')->orderByDesc('arrival')->orderByDesc('id')->limit(50)->get();
        $stayed = $bookings->filter(fn (Booking $booking): bool => in_array($booking->status, [BookingStatus::CheckedIn, BookingStatus::CheckedOut], true));
        $held = $bookings->filter(fn (Booking $booking): bool => ! in_array($booking->status, [BookingStatus::Cancelled, BookingStatus::NoShow], true));
        $today = now($currentHotel->hotel()->timezone)->toDateString();

        return Inertia::render('Guests/Show', [
            'guest' => [
                'id' => $guest->id,
                'first_name' => $guest->first_name,
                'last_name' => $guest->last_name,
                'name' => $guest->fullName(),
                'email' => $guest->email,
                'phone' => $guest->phone,
                'nationality' => $guest->nationality,
                'nationality_name' => $guest->nationality ? (Intl::countries()[$guest->nationality] ?? $guest->nationality) : null,
                'country_code' => $guest->country_code,
                'country_name' => $guest->country_code ? (Intl::countries()[$guest->country_code] ?? $guest->country_code) : null,
                'address' => $guest->address,
                'city' => $guest->city,
                'date_of_birth' => $guest->date_of_birth?->toDateString(),
                'created_at' => $guest->created_at?->toIso8601String(),
                'merged_into' => $guest->merged_into_guest_id ? ['id' => $guest->merged_into_guest_id, 'name' => Guest::query()->find($guest->merged_into_guest_id)?->fullName()] : null,
            ],
            'stats' => [
                'stays' => $stayed->count(),
                'nights' => $stayed->sum(fn (Booking $booking): int => $booking->nightsCount()),
                'upcoming' => $held->filter(fn (Booking $booking): bool => $booking->status === BookingStatus::Confirmed && $booking->departure->toDateString() >= $today)->count(),
                'booked' => $this->sumAmounts($held),
                'currency' => $currentHotel->hotel()->currency,
                'last_stay' => $stayed->max(fn (Booking $booking): string => $booking->departure->toDateString()),
            ],
            'documents' => GuestDocument::query()->where('guest_id', $guest->id)->orderByDesc('id')->get()->map(fn (GuestDocument $document): array => [
                'id' => $document->id,
                'type' => $document->type->value,
                'type_label' => $document->type->label(),
                'masked' => $document->masked(),
                'issuing_country' => $document->issuing_country,
                'expiry_date' => $document->expiry_date?->toDateString(),
                'expired' => $document->expiry_date !== null && $document->expiry_date->toDateString() < $today,
                'verified_at' => $document->verified_at?->toIso8601String(),
            ])->all(),
            'bookings' => $bookings->map(fn (Booking $booking): array => [
                'id' => $booking->id,
                'number' => $booking->number,
                'arrival' => $booking->arrival->toDateString(),
                'departure' => $booking->departure->toDateString(),
                'nights' => $booking->nightsCount(),
                'status' => $booking->status->value,
                'source' => $booking->source->value,
                'rooms_count' => $booking->rooms_count,
                'total_amount' => $booking->total_amount,
            ])->all(),
            'duplicates' => $user->can(Permission::MergeGuests) && $guest->merged_into_guest_id === null
                ? $this->guests->duplicatesOf($guest)->map(fn (array $match): array => [
                    'id' => $match['guest']->id,
                    'name' => $match['guest']->fullName(),
                    'email' => $match['guest']->email,
                    'phone' => $match['guest']->phone,
                    'reasons' => $match['reasons'],
                ])->values()->all()
                : [],
            'can' => [
                'edit' => $user->can(Permission::ManageBookings),
                'reveal' => $user->can(Permission::ViewIdDocuments),
                'merge' => $user->can(Permission::MergeGuests),
            ],
            ...$this->options(),
        ]);
    }

    public function edit(Guest $guest): Response
    {
        return Inertia::render('Guests/Edit', [
            'guest' => [
                ...$guest->only(['id', 'first_name', 'last_name', 'email', 'phone', 'nationality', 'country_code', 'address', 'city']),
                'date_of_birth' => $guest->date_of_birth?->toDateString(),
            ],
            ...$this->options(),
        ]);
    }

    public function update(GuestRequest $request, Guest $guest): RedirectResponse
    {
        $this->guests->update($guest, $request->validated());

        return redirect()->route('admin.guests.show', $guest)->with('success', __('flash.guest_updated', ['name' => $guest->fullName()]));
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     */
    private function sumAmounts(Collection $bookings): string
    {
        return (string) $bookings->reduce(fn (BigDecimal $sum, Booking $booking): BigDecimal => $sum->plus($booking->total_amount), BigDecimal::zero())->toScale(2);
    }

    /**
     * @return array<string, mixed>
     */
    private function options(): array
    {
        return [
            'countries' => collect(Intl::countries())->map(fn (string $name, string $code): array => ['value' => $code, 'label' => $name])->values()->all(),
            'documentTypes' => DocumentType::options(),
        ];
    }
}
