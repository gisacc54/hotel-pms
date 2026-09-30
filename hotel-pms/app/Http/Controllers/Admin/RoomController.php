<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Rooms\RoomRangeRequest;
use App\Http\Requests\Admin\Rooms\RoomRequest;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\Inventory\NoAvailability;
use App\Services\Inventory\RoomService;
use App\Support\PerPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Rooms (FR-2.3). Admin and Manager (rooms.manage). Rooms of other hotels never bind (404).
 */
class RoomController extends Controller
{
    /**
     * @var list<string>
     */
    private const SORTABLE = ['number', 'floor', 'sort_order', 'updated_at'];

    public function __construct(private readonly RoomService $rooms) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'status', 'room_type_id', 'sort', 'dir', PerPage::KEY]);
        $perPage = PerPage::control($request, 25);
        $sort = in_array($filters['sort'] ?? null, self::SORTABLE, true) ? $filters['sort'] : null;
        $dir = ($filters['dir'] ?? null) === 'desc' ? 'desc' : 'asc';

        $rooms = Room::query()
            ->with('roomType:id,name,code')
            ->when(is_string($filters['search'] ?? null) ? trim($filters['search']) : '', function (Builder $query, string $search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $query) => $query->whereLike('number', $like)->orWhereLike('floor', $like));
            })
            ->when(ctype_digit((string) ($filters['room_type_id'] ?? '')), fn (Builder $query) => $query->where('room_type_id', (int) $filters['room_type_id']))
            ->when(in_array($filters['status'] ?? null, ['active', 'inactive'], true), fn (Builder $query) => $query->where('is_active', $filters['status'] === 'active'))
            ->when($sort, fn (Builder $query) => $query->orderBy($sort, $dir), fn (Builder $query) => $query->orderBy('room_type_id')->orderBy('sort_order')->orderBy('number'))
            ->orderBy('id')
            ->paginate($perPage['size'])
            ->withQueryString()
            ->through(fn (Room $room): array => [
                'id' => $room->id,
                'number' => $room->number,
                'floor' => $room->floor,
                'room_type' => ['id' => $room->roomType->id, 'name' => $room->roomType->name, 'code' => $room->roomType->code],
                'sort_order' => $room->sort_order,
                'is_active' => $room->is_active,
                'updated_at' => $room->updated_at?->toIso8601String(),
            ]);

        return Inertia::render('Rooms/Index', [
            'rooms' => $rooms,
            'filters' => (object) $filters,
            'perPage' => $perPage,
            'roomTypeOptions' => $this->roomTypeOptions(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Rooms/Create', [
            'roomTypeOptions' => $this->roomTypeOptions(activeOnly: true),
            'maxRange' => RoomService::MAX_RANGE,
        ]);
    }

    public function store(RoomRequest $request): RedirectResponse
    {
        $room = $this->rooms->create($request->validated());

        return redirect()->route('admin.rooms.index')->with('success', __('flash.room_created', ['number' => $room->number]));
    }

    public function storeRange(RoomRangeRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $rooms = $this->rooms->createRange(
            (int) $validated['first_number'],
            (int) $validated['last_number'],
            (string) ($validated['prefix'] ?? ''),
            ['room_type_id' => (int) $validated['room_type_id'], 'floor' => $validated['floor'] ?? null, 'is_active' => $validated['is_active']],
        );

        return redirect()->route('admin.rooms.index', ['room_type_id' => $validated['room_type_id']])
            ->with('success', trans_choice('flash.rooms_created', $rooms->count(), ['count' => $rooms->count()]));
    }

    public function edit(Room $room): Response
    {
        return Inertia::render('Rooms/Edit', [
            'room' => $room->only(['id', 'room_type_id', 'number', 'floor', 'notes', 'sort_order', 'is_active']),
            'roomTypeOptions' => $this->roomTypeOptions(),
            'deleteBlockedReason' => $this->rooms->deleteBlockedReason($room),
        ]);
    }

    public function update(RoomRequest $request, Room $room): RedirectResponse
    {
        try {
            $this->rooms->update($room, $request->validated());
        } catch (NoAvailability $e) {
            throw ValidationException::withMessages(['is_active' => $e->getMessage()]);
        }

        return redirect()->route('admin.rooms.index')->with('success', __('flash.room_updated', ['number' => $room->number]));
    }

    public function destroy(Room $room): RedirectResponse
    {
        if ($reason = $this->rooms->deleteBlockedReason($room)) {
            return back(303)->with('error', $reason);
        }

        $this->rooms->delete($room);

        return redirect()->route('admin.rooms.index')->with('success', __('flash.room_deleted', ['number' => $room->number]));
    }

    /**
     * @return list<array{value: string, label: string, active: bool}>
     */
    private function roomTypeOptions(bool $activeOnly = false): array
    {
        return RoomType::query()
            ->when($activeOnly, fn (Builder $query) => $query->where('is_active', true))
            ->orderBy('sort_order')->orderBy('name')
            ->get(['id', 'name', 'code', 'is_active'])
            ->map(fn (RoomType $type): array => ['value' => (string) $type->id, 'label' => "{$type->name} ({$type->code})", 'active' => $type->is_active])
            ->all();
    }
}
