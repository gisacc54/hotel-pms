<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Seasons\SeasonRequest;
use App\Models\RatePlan;
use App\Models\RateSeason;
use App\Models\RateSeasonPrice;
use App\Services\Rates\SeasonService;
use App\Support\Hotel\CurrentHotel;
use App\Support\PerPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Seasons (FR-2.5). Admin and Manager (rates.manage): changing seasons changes prices.
 */
class SeasonController extends Controller
{
    public function __construct(private readonly SeasonService $seasons) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'status', PerPage::KEY]);
        $perPage = PerPage::control($request, 25);

        $seasons = RateSeason::query()
            ->withCount('prices')
            ->when(is_string($filters['search'] ?? null) ? trim($filters['search']) : '', fn (Builder $query, string $search) => $query->whereLike('name', '%'.addcslashes($search, '%_\\').'%'))
            ->when(in_array($filters['status'] ?? null, ['active', 'inactive'], true), fn (Builder $query) => $query->where('is_active', $filters['status'] === 'active'))
            ->orderBy('first_night')->orderBy('id')
            ->paginate($perPage['size'])
            ->withQueryString()
            ->through(fn (RateSeason $season): array => [
                'id' => $season->id,
                'name' => $season->name,
                'first_night' => $season->first_night->toDateString(),
                'last_night' => $season->last_night->toDateString(),
                'is_active' => $season->is_active,
                'prices_count' => $season->prices_count,
            ]);

        return Inertia::render('Seasons/Index', [
            'seasons' => $seasons,
            'filters' => (object) $filters,
            'perPage' => $perPage,
        ]);
    }

    public function create(CurrentHotel $currentHotel): Response
    {
        return Inertia::render('Seasons/Create', [
            'plans' => $this->plans(null),
            'currency' => $currentHotel->hotel()->currency,
        ]);
    }

    public function store(SeasonRequest $request): RedirectResponse
    {
        $season = $this->seasons->save(null, $request->validated());

        return redirect()->route('admin.seasons.index')->with('success', __('flash.season_created', ['name' => $season->name]));
    }

    public function edit(RateSeason $season, CurrentHotel $currentHotel): Response
    {
        return Inertia::render('Seasons/Edit', [
            'season' => [
                'id' => $season->id,
                'name' => $season->name,
                'first_night' => $season->first_night->toDateString(),
                'last_night' => $season->last_night->toDateString(),
                'is_active' => $season->is_active,
            ],
            'plans' => $this->plans($season),
            'currency' => $currentHotel->hotel()->currency,
        ]);
    }

    public function update(SeasonRequest $request, RateSeason $season): RedirectResponse
    {
        $this->seasons->save($season, $request->validated());

        return redirect()->route('admin.seasons.index')->with('success', __('flash.season_updated', ['name' => $season->name]));
    }

    public function destroy(RateSeason $season): RedirectResponse
    {
        $this->seasons->delete($season);

        return redirect()->route('admin.seasons.index')->with('success', __('flash.season_deleted', ['name' => $season->name]));
    }

    /**
     * Rate plans with their own prices (derived plans follow their parent), with this season's
     * prices if any.
     *
     * @return list<array<string, mixed>>
     */
    private function plans(?RateSeason $season): array
    {
        $prices = $season ? RateSeasonPrice::query()->where('rate_season_id', $season->id)->get()->keyBy('rate_plan_id') : collect();

        return RatePlan::query()
            ->with('roomType:id,name,code,sort_order')
            ->whereNull('parent_rate_plan_id')
            ->get()
            ->sortBy(fn (RatePlan $plan): string => sprintf('%05d|%s|%05d|%s', $plan->roomType->sort_order, $plan->roomType->name, $plan->sort_order, $plan->name))
            ->map(fn (RatePlan $plan): array => [
                'id' => $plan->id,
                'name' => $plan->name,
                'code' => $plan->code,
                'room_type' => $plan->roomType->name,
                'room_type_code' => $plan->roomType->code,
                'is_active' => $plan->is_active,
                'base_price' => $plan->base_price,
                'weekend_price' => $plan->weekend_price,
                'price' => $prices->get($plan->id)?->price,
                'season_weekend_price' => $prices->get($plan->id)?->weekend_price,
            ])
            ->values()
            ->all();
    }
}
