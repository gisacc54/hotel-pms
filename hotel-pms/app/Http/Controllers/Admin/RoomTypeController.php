<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RoomTypes\RoomTypeRequest;
use App\Models\RoomType;
use App\Services\RoomTypeService;
use App\Support\PerPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Room types (FR-2.2). Admin and Manager (room_types.manage, enforced on the routes and in the
 * form request). Records of other hotels never bind (HotelScope → 404).
 */
class RoomTypeController extends Controller
{
    /**
     * @var list<string>
     */
    private const SORTABLE = ['name', 'code', 'max_adults', 'sort_order', 'updated_at'];

    public function __construct(private readonly RoomTypeService $roomTypes) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'status', 'sort', 'dir', PerPage::KEY]);
        $perPage = PerPage::control($request, 15);
        $sort = in_array($filters['sort'] ?? null, self::SORTABLE, true) ? $filters['sort'] : null;
        $dir = ($filters['dir'] ?? null) === 'desc' ? 'desc' : 'asc';

        $roomTypes = RoomType::query()
            ->withCount(['rooms' => fn (Builder $query) => $query->where('is_active', true)])
            ->when(is_string($filters['search'] ?? null) ? trim($filters['search']) : '', function (Builder $query, string $search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $query) => $query->whereLike('name', $like)->orWhereLike('code', $like));
            })
            ->when(in_array($filters['status'] ?? null, ['active', 'inactive'], true), fn (Builder $query) => $query->where('is_active', $filters['status'] === 'active'))
            ->when($sort, fn (Builder $query) => $query->orderBy($sort, $dir), fn (Builder $query) => $query->orderBy('sort_order')->orderBy('name'))
            ->orderBy('id')
            ->paginate($perPage['size'])
            ->withQueryString()
            ->through(fn (RoomType $roomType): array => [
                'id' => $roomType->id,
                'name' => $roomType->name,
                'code' => $roomType->code,
                'bed_setup' => $roomType->bed_setup,
                'max_adults' => $roomType->max_adults,
                'max_children' => $roomType->max_children,
                'max_infants' => $roomType->max_infants,
                'sort_order' => $roomType->sort_order,
                'rooms_count' => $roomType->rooms_count,
                'is_active' => $roomType->is_active,
                'is_mapped_to_channex' => $roomType->isMappedToChannex(),
                'updated_at' => $roomType->updated_at?->toIso8601String(),
            ]);

        return Inertia::render('RoomTypes/Index', [
            'roomTypes' => $roomTypes,
            'filters' => (object) $filters,
            'perPage' => $perPage,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('RoomTypes/Create', [
            'limits' => RoomTypeRequest::LIMITS,
        ]);
    }

    public function store(RoomTypeRequest $request): RedirectResponse
    {
        $roomType = $this->roomTypes->create($request->validated());

        return redirect()->route('admin.room-types.index')
            ->with('success', __('flash.room_type_created', ['name' => $roomType->name]));
    }

    public function edit(RoomType $roomType): Response
    {
        return Inertia::render('RoomTypes/Edit', [
            'roomType' => [
                ...$roomType->only(['id', 'name', 'code', 'description', 'max_adults', 'max_children', 'max_infants', 'bed_setup', 'sort_order', 'is_active']),
                'is_mapped_to_channex' => $roomType->isMappedToChannex(),
            ],
            'limits' => RoomTypeRequest::LIMITS,
            'deleteBlockedReason' => $this->roomTypes->deleteBlockedReason($roomType),
        ]);
    }

    public function update(RoomTypeRequest $request, RoomType $roomType): RedirectResponse
    {
        $this->roomTypes->update($roomType, $request->validated());

        return redirect()->route('admin.room-types.index')
            ->with('success', __('flash.room_type_updated', ['name' => $roomType->name]));
    }

    public function destroy(RoomType $roomType): RedirectResponse
    {
        if ($reason = $this->roomTypes->deleteBlockedReason($roomType)) {
            return back(303)->with('error', $reason);
        }

        $this->roomTypes->delete($roomType);

        return redirect()->route('admin.room-types.index')
            ->with('success', __('flash.room_type_deleted', ['name' => $roomType->name]));
    }
}
