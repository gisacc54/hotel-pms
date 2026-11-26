<?php

namespace App\Http\Controllers\Admin\Bookings;

use App\Enums\BookingRoomStatus;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Bookings\StoreBookingRequest;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\Guest;
use App\Models\RatePlan;
use App\Models\RoomAssignment;
use App\Models\RoomType;
use App\Services\Billing\FolioStatement;
use App\Services\Billing\FolioStatements;
use App\Services\Bookings\BookingService;
use App\Services\Bookings\CancellationFees;
use App\Services\Bookings\StayService;
use App\Support\Hotel\HotelClock;
use App\Support\Intl;
use App\Support\Money\Money;
use App\Support\PerPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Bookings (FR-4.1, FR-4.5, FR-4.6): list and details for everyone with bookings.view; creating
 * with bookings.manage. Changes, cancellations and stays have their own controllers.
 */
class BookingController extends Controller
{
    /**
     * @var list<string>
     */
    private const PERIODS = ['upcoming', 'in_house', 'past', 'all'];

    public function index(Request $request, HotelClock $clock): Response
    {
        $filters = $request->only(['search', 'status', 'source', 'period', PerPage::KEY]);
        $perPage = PerPage::control($request, 25);
        $period = in_array($filters['period'] ?? null, self::PERIODS, true) ? $filters['period'] : 'upcoming';
        $today = $clock->today()->toDateString();
        $search = is_string($filters['search'] ?? null) ? trim($filters['search']) : '';

        $bookings = Booking::query()
            ->with(['guest:id,first_name,last_name,phone,email', 'rooms:id,booking_id,room_type_id,status', 'rooms.roomType:id,code'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';
                $digits = ltrim((string) preg_replace('/\D+/', '', $search), '0');

                $query->where(function (Builder $query) use ($like, $digits): void {
                    $query->whereRaw('lower(number) LIKE ?', [$like])
                        ->orWhereRaw('lower(ota_reservation_code) LIKE ?', [$like])
                        ->orWhereHas('guest', function (Builder $guest) use ($like, $digits): void {
                            $guest->whereRaw("lower(first_name || ' ' || last_name) LIKE ?", [$like])
                                ->orWhereLike('email', $like)
                                ->when(strlen($digits) >= 4, fn (Builder $guest) => $guest->orWhere('phone_digits', 'like', '%'.$digits.'%'));
                        });
                });
            })
            ->when(in_array($filters['status'] ?? null, BookingStatus::values(), true), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(in_array($filters['source'] ?? null, BookingSource::values(), true), fn (Builder $query) => $query->where('source', $filters['source']))
            ->when($period === 'upcoming', fn (Builder $query) => $query->where('departure', '>=', $today)->whereIn('status', [BookingStatus::Confirmed->value, BookingStatus::CheckedIn->value]))
            ->when($period === 'in_house', fn (Builder $query) => $query->where('status', BookingStatus::CheckedIn->value))
            ->when($period === 'past', fn (Builder $query) => $query->where('departure', '<', $today))
            ->when(in_array($period, ['upcoming', 'in_house'], true), fn (Builder $query) => $query->orderBy('arrival'), fn (Builder $query) => $query->orderByDesc('arrival'))
            ->orderBy('id')
            ->paginate($perPage['size'])
            ->withQueryString()
            ->through(fn (Booking $booking): array => [
                'id' => $booking->id,
                'number' => $booking->number,
                'ota_reservation_code' => $booking->ota_reservation_code,
                'ota_name' => $booking->ota_name,
                'guest' => ['id' => $booking->guest->id, 'name' => $booking->guest->fullName(), 'phone' => $booking->guest->phone],
                'arrival' => $booking->arrival->toDateString(),
                'departure' => $booking->departure->toDateString(),
                'nights' => $booking->nightsCount(),
                'rooms' => $booking->rooms->filter(fn (BookingRoom $room): bool => $room->status === BookingRoomStatus::Active)->map(fn (BookingRoom $room): ?string => $room->roomType?->code)->values()->all(),
                'status' => $booking->status->value,
                'source' => $booking->source->value,
                'total_amount' => $booking->total_amount,
                'currency' => $booking->currency,
            ]);

        return Inertia::render('Bookings/Index', [
            'bookings' => $bookings,
            'filters' => (object) [...$filters, 'period' => $period],
            'perPage' => $perPage,
            'statusOptions' => BookingStatus::options(),
            'sourceOptions' => BookingSource::options(),
        ]);
    }

    public function create(Request $request, HotelClock $clock): Response
    {
        $guest = ctype_digit((string) $request->query('guest_id')) ? Guest::query()->active()->find((int) $request->query('guest_id')) : null;

        return Inertia::render('Bookings/Create', [
            ...self::formOptions($clock),
            'guest' => $guest ? ['id' => $guest->id, 'name' => $guest->fullName(), 'email' => $guest->email, 'phone' => $guest->phone] : null,
            'defaults' => [
                'arrival' => $clock->today()->toDateString(),
                'departure' => $clock->today()->addDay()->toDateString(),
            ],
        ]);
    }

    public function store(StoreBookingRequest $request, BookingService $bookings): RedirectResponse
    {
        $booking = $bookings->createDirect($request->validated(), $request->user());

        return redirect()->route('admin.bookings.show', $booking)->with('success', __('flash.booking_created', ['number' => $booking->number]));
    }

    public function show(Request $request, Booking $booking, FolioStatements $statements, CancellationFees $fees, HotelClock $clock, StayService $stays): Response
    {
        $booking->load(['guest', 'creator:id,name', 'rooms.roomType:id,name,code', 'rooms.ratePlan:id,name,code,meal_plan,cancellation_policy_id', 'rooms.nights']);
        $user = $request->user();
        $confirmed = $booking->status === BookingStatus::Confirmed;
        $inHouse = $booking->status === BookingStatus::CheckedIn;
        $today = $clock->today()->toDateString();
        $canAssign = $confirmed && $user->can(Permission::ManageBookings);
        $canMove = $inHouse && $user->can(Permission::CheckInOut);
        $assignments = RoomAssignment::query()
            ->whereIn('booking_room_id', $booking->rooms->modelKeys())
            ->whereNull('released_at')
            ->with('room:id,number,room_type_id,housekeeping_status')
            ->orderBy('stay')
            ->get()
            ->groupBy('booking_room_id');

        $rooms = $booking->rooms->map(function (BookingRoom $room) use ($assignments, $booking, $stays, $today, $canAssign, $canMove): array {
            $breakdown = $room->nights->isEmpty() ? null : self::nightTaxes($room, $booking->currency);

            return [
                'id' => $room->id,
                'position' => $room->position,
                'status' => $room->status->value,
                'room_type' => $room->roomType ? ['id' => $room->roomType->id, 'name' => $room->roomType->name, 'code' => $room->roomType->code] : null,
                'rate_plan' => $room->ratePlan ? ['id' => $room->ratePlan->id, 'name' => $room->ratePlan->name, 'code' => $room->ratePlan->code, 'meal_plan' => $room->ratePlan->meal_plan->label()] : null,
                'arrival' => $room->arrival->toDateString(),
                'departure' => $room->departure->toDateString(),
                'adults' => $room->adults,
                'children' => $room->children,
                'infants' => $room->infants,
                'amount' => $room->amount,
                'nights' => $room->nights->map(fn ($night): array => ['date' => $night->date->toDateString(), 'price' => $night->price])->all(),
                'taxes' => $breakdown,
                'assignments' => ($assignments->get($room->id) ?? collect())->map(fn (RoomAssignment $assignment): array => [
                    'id' => $assignment->id,
                    'room' => ['id' => $assignment->room->id, 'number' => $assignment->room->number, 'housekeeping_status' => $assignment->room->housekeeping_status->value],
                    'from' => $assignment->bounds()[0],
                    'until' => $assignment->bounds()[1],
                ])->values()->all(),
                'choice' => ($canAssign || $canMove) && $room->status === BookingRoomStatus::Active && $room->departure->toDateString() > $today
                    ? StayController::roomChoice($room, $stays, $canAssign ? $room->arrival->toDateString() : max($today, $room->arrival->toDateString()))
                    : null,
            ];
        })->values();

        $active = $rooms->where('status', 'active');
        $bills = $statements->forBooking($booking);
        $billSum = fn (callable $value): string => Money::sum(array_map($value, $bills), $booking->currency)->toDecimal();
        $sum = fn (string $key): string => Money::sum($active->map(fn (array $room): Money => Money::of($room['taxes'][$key] ?? '0', $booking->currency))->all(), $booking->currency)->toDecimal();
        $events = Arr::dot((array) __('activity.events'));

        return Inertia::render('Bookings/Show', [
            'booking' => [
                'id' => $booking->id,
                'number' => $booking->number,
                'status' => $booking->status->value,
                'source' => $booking->source->value,
                'is_ota' => $booking->isOta(),
                'ota_name' => $booking->ota_name,
                'ota_reservation_code' => $booking->ota_reservation_code,
                'arrival' => $booking->arrival->toDateString(),
                'departure' => $booking->departure->toDateString(),
                'nights' => $booking->nightsCount(),
                'adults' => $booking->adults,
                'children' => $booking->children,
                'infants' => $booking->infants,
                'arrival_time' => $booking->arrival_time,
                'notes' => $booking->notes,
                'currency' => $booking->currency,
                'total_amount' => $booking->total_amount,
                'payment_collect' => $booking->payment_collect->value,
                'payment_status' => $booking->payment_status->value,
                'created_at' => $booking->created_at?->toIso8601String(),
                'created_by' => $booking->creator?->name,
                'confirmation_sent_at' => $booking->confirmation_sent_at?->toIso8601String(),
                'checked_in_at' => $booking->checked_in_at?->toIso8601String(),
                'checked_out_at' => $booking->checked_out_at?->toIso8601String(),
                'cancelled_at' => $booking->cancelled_at?->toIso8601String(),
                'cancellation_reason' => $booking->cancellation_reason,
                'cancellation_fee' => $booking->cancellation_fee,
                'no_show_at' => $booking->no_show_at?->toIso8601String(),
            ],
            'guest' => [
                'id' => $booking->guest->id,
                'name' => $booking->guest->fullName(),
                'email' => $booking->guest->email,
                'phone' => $booking->guest->phone,
                'nationality' => $booking->guest->nationality,
            ],
            'rooms' => $rooms->all(),
            'totals' => [
                'amount' => $booking->total_amount,
                'included_taxes' => $sum('included'),
                'added_taxes' => $sum('added'),
                'total' => Money::of($booking->total_amount, $booking->currency)->plus(Money::of($sum('added'), $booking->currency))->toDecimal(),
            ],
            'bill' => [
                'count' => count($bills),
                'total' => $billSum(fn (FolioStatement $statement): Money => $statement->total()),
                'prepaid' => $billSum(fn (FolioStatement $statement): Money => $statement->prepaid()),
                'paid' => $billSum(fn (FolioStatement $statement): Money => $statement->paid()),
                'balance' => $billSum(fn (FolioStatement $statement): Money => $statement->balance()),
            ],
            'history' => ActivityLog::query()->with('user:id,name')
                ->where('subject_type', 'booking')->where('subject_id', $booking->id)
                ->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get()
                ->map(fn (ActivityLog $entry): array => [
                    'id' => $entry->id,
                    'event' => $entry->event,
                    'label' => $events[$entry->event] ?? $entry->event,
                    'user' => $entry->user?->name,
                    'created_at' => $entry->created_at?->toIso8601String(),
                ])->all(),
            'fees' => $confirmed ? [
                'cancel' => $fees->forBooking($booking)->toArray(),
                'no_show' => $fees->forBooking($booking, noShow: true)->toArray(),
            ] : null,
            'can' => [
                'manage' => $user->can(Permission::ManageBookings),
                'cancel' => $user->can(Permission::CancelBookings),
                'cancel_without_reason' => $user->can(Permission::CancelBookingsWithoutReason),
                'check_in_out' => $user->can(Permission::CheckInOut),
                'override_room_status' => $user->can(Permission::OverrideRoomStatus),
                'change_stay' => $confirmed && ! $booking->isOta() && $user->can(Permission::ManageBookings),
                'edit_details' => $booking->status->holdsRooms() && $user->can(Permission::ManageBookings),
                'cancel_booking' => $confirmed && ! $booking->isOta() && $user->can(Permission::CancelBookings),
                'mark_no_show' => $confirmed && $today >= $booking->arrival->toDateString() && $user->can(Permission::CancelBookings),
                'check_in' => $confirmed && $today >= $booking->arrival->toDateString() && $today < $booking->departure->toDateString() && $user->can(Permission::CheckInOut),
                'check_out' => $inHouse && $user->can(Permission::CheckInOut),
                'check_out_with_balance' => $user->can(Permission::CheckOutWithBalance),
                'record_payments' => $user->can(Permission::RecordPayments),
                'assign_room' => $canAssign,
                'move_room' => $canMove,
                'extend' => $inHouse && $user->can(Permission::ManageBookings),
                'registration_card' => in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::CheckedIn, BookingStatus::CheckedOut], true) && $user->can(Permission::CheckInOut),
            ],
            'stay' => [
                'today' => $today,
                'early_departure' => $inHouse && $today < $booking->departure->toDateString(),
                'last_departure' => $clock->horizonEnd()->addDay()->toDateString(),
            ],
            'ratePlans' => $canMove ? RatePlan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'room_type_id', 'name'])
                ->map(fn (RatePlan $plan): array => $plan->only(['id', 'room_type_id', 'name']))->all() : [],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function formOptions(HotelClock $clock): array
    {
        return [
            'roomTypes' => RoomType::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')
                ->get(['id', 'name', 'code', 'max_adults', 'max_children', 'max_infants'])
                ->map(fn (RoomType $type): array => $type->only(['id', 'name', 'code', 'max_adults', 'max_children', 'max_infants']))->all(),
            'ratePlans' => RatePlan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')
                ->get(['id', 'room_type_id', 'name', 'code', 'meal_plan'])
                ->map(fn (RatePlan $plan): array => ['id' => $plan->id, 'room_type_id' => $plan->room_type_id, 'name' => $plan->name, 'code' => $plan->code, 'meal_plan' => $plan->meal_plan->label()])->all(),
            'sourceOptions' => array_values(array_filter(BookingSource::options(), fn (array $option): bool => $option['value'] !== BookingSource::Ota->value)),
            'countries' => collect(Intl::countries())->map(fn (string $name, string $code): array => ['value' => $code, 'label' => $name])->values()->all(),
            'range' => ['today' => $clock->today()->toDateString(), 'last_departure' => $clock->horizonEnd()->addDay()->toDateString()],
        ];
    }

    /**
     * A room's nights with the taxes they were priced with, in the shape of TaxBreakdown::toArray().
     *
     * @return array{price: string, net: string, included: string, added: string, total: string, lines: list<array{tax_id: int, name: string, inclusive: bool, amount: string}>}
     */
    private static function nightTaxes(BookingRoom $room, string $currency): array
    {
        $sum = fn (string $column): Money => Money::sum($room->nights->map(fn ($night): Money => Money::of((string) $night->{$column}, $currency))->all(), $currency);
        $price = $sum('price');
        $included = $sum('tax_included');
        $added = $sum('tax_added');

        return [
            'price' => $price->toDecimal(),
            'net' => $price->minus($included)->toDecimal(),
            'included' => $included->toDecimal(),
            'added' => $added->toDecimal(),
            'total' => $price->plus($added)->toDecimal(),
            'lines' => FolioStatements::sumTaxes($room->nights->map(fn ($night): array => $night->taxes ?? [])->all(), $currency),
        ];
    }
}
