<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RoomBlocks\StoreRoomBlockRequest;
use App\Models\Room;
use App\Models\RoomAssignment;
use App\Models\RoomBlock;
use App\Models\RoomType;
use App\Services\Inventory\NoAvailability;
use App\Services\Inventory\RoomBlockService;
use App\Support\Hotel\HotelClock;
use App\Support\PerPage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Room blocks for maintenance (FR-3.5). Admin and Manager (rooms.manage). Blocks lower
 * availability; releasing one gives the rooms back. Never deleted.
 */
class RoomBlockController extends Controller
{
    public function __construct(private readonly RoomBlockService $blocks) {}

    public function index(Request $request, HotelClock $clock): Response
    {
        $filters = $request->only(['status', 'search', PerPage::KEY]);
        $perPage = PerPage::control($request, 25);
        $status = in_array($filters['status'] ?? null, ['active', 'released', 'all'], true) ? $filters['status'] : 'active';

        $blocks = RoomBlock::query()
            ->with(['creator:id,name', 'releaser:id,name'])
            ->when($status === 'active', fn (Builder $query) => $query->whereNull('released_at')->where('last_night', '>=', $clock->today()->toDateString()))
            ->when($status === 'released', fn (Builder $query) => $query->whereNotNull('released_at'))
            ->when(is_string($filters['search'] ?? null) ? trim($filters['search']) : '', function (Builder $query, string $search): void {
                $query->whereLike('reason', '%'.addcslashes($search, '%_\\').'%');
            })
            ->orderBy('first_night')
            ->orderBy('id')
            ->paginate($perPage['size'])
            ->withQueryString();

        $roomNumbers = RoomAssignment::query()
            ->whereIn('room_block_id', $blocks->getCollection()->modelKeys())
            ->join('rooms', 'rooms.id', '=', 'room_assignments.room_id')
            ->orderBy('rooms.number')
            ->get(['room_assignments.room_block_id', 'rooms.number'])
            ->groupBy('room_block_id')
            ->map(fn ($rows) => $rows->pluck('number')->all());

        return Inertia::render('RoomBlocks/Index', [
            'blocks' => $blocks->through(fn (RoomBlock $block): array => [
                'id' => $block->id,
                'reason' => $block->reason,
                'notes' => $block->notes,
                'first_night' => $block->first_night->toDateString(),
                'last_night' => $block->last_night->toDateString(),
                'rooms' => $roomNumbers[$block->id] ?? [],
                'created_by' => $block->creator?->name,
                'created_at' => $block->created_at?->toIso8601String(),
                'released_at' => $block->released_at?->toIso8601String(),
                'released_by' => $block->releaser?->name,
                'release_reason' => $block->release_reason,
            ]),
            'filters' => (object) [...$filters, 'status' => $status],
            'perPage' => $perPage,
        ]);
    }

    public function create(Request $request, HotelClock $clock): Response
    {
        $rooms = Room::query()
            ->where('is_active', true)
            ->whereHas('roomType', fn (Builder $query) => $query->where('is_active', true))
            ->orderBy('sort_order')->orderBy('number')
            ->get(['id', 'number', 'room_type_id']);

        $types = RoomType::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'code']);
        $firstNight = $this->date($request->query('first_night')) ?? $clock->today()->toDateString();

        return Inertia::render('RoomBlocks/Create', [
            'roomGroups' => $types->map(fn (RoomType $type): array => [
                'id' => $type->id,
                'name' => $type->name,
                'code' => $type->code,
                'rooms' => $rooms->where('room_type_id', $type->id)->map(fn (Room $room): array => ['id' => $room->id, 'number' => $room->number])->values()->all(),
            ])->filter(fn (array $group): bool => $group['rooms'] !== [])->values()->all(),
            'defaults' => [
                'room_type_id' => ctype_digit((string) $request->query('room_type_id')) ? (int) $request->query('room_type_id') : null,
                'first_night' => $firstNight,
                'last_night' => $firstNight,
            ],
            'horizon' => ['first' => $clock->today()->toDateString(), 'last' => $clock->horizonEnd()->toDateString()],
        ]);
    }

    public function store(StoreRoomBlockRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $block = $this->blocks->block(
                array_map('intval', $validated['room_ids']),
                CarbonImmutable::createFromFormat('!Y-m-d', $validated['first_night']),
                CarbonImmutable::createFromFormat('!Y-m-d', $validated['last_night']),
                $validated['reason'],
                $validated['notes'] ?? null,
                $request->user(),
            );
        } catch (NoAvailability $e) {
            throw ValidationException::withMessages(['room_ids' => $e->getMessage()]);
        }

        return redirect()->route('admin.room-blocks.index')
            ->with('success', trans_choice('flash.rooms_blocked', count($validated['room_ids']), ['count' => count($validated['room_ids']), 'reason' => $block->reason]));
    }

    public function release(Request $request, RoomBlock $roomBlock): RedirectResponse
    {
        $validated = $request->validate(['release_reason' => ['nullable', 'string', 'max:255']]);

        try {
            $this->blocks->release($roomBlock, $validated['release_reason'] ?? null, $request->user());
        } catch (ValidationException $e) {
            return back(303)->with('error', collect($e->errors())->flatten()->first());
        }

        return back(303)->with('success', __('flash.room_block_released', ['reason' => $roomBlock->reason]));
    }

    private function date(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }
}
