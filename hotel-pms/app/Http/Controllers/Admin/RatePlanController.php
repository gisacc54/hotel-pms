<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdjustmentType;
use App\Enums\MealPlan;
use App\Enums\PricingMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RatePlans\RatePlanRequest;
use App\Models\CancellationPolicy;
use App\Models\RatePlan;
use App\Models\RatePlanOccupancyOption;
use App\Models\RateSeasonPrice;
use App\Models\RoomType;
use App\Services\Rates\RatePlanService;
use App\Support\Hotel\CurrentHotel;
use App\Support\PerPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Rate plans (FR-2.4–2.9). Admin and Manager (rate_plans.manage). Plans of other hotels never
 * bind (404). Prices per date are changed in the calendar (rates.manage).
 */
class RatePlanController extends Controller
{
    /**
     * @var list<string>
     */
    private const SORTABLE = ['name', 'code', 'sort_order', 'updated_at'];

    public function __construct(private readonly RatePlanService $plans) {}

    public function index(Request $request, CurrentHotel $currentHotel): Response
    {
        $filters = $request->only(['search', 'status', 'room_type_id', 'sort', 'dir', PerPage::KEY]);
        $perPage = PerPage::control($request, 25);
        $sort = in_array($filters['sort'] ?? null, self::SORTABLE, true) ? $filters['sort'] : null;
        $dir = ($filters['dir'] ?? null) === 'desc' ? 'desc' : 'asc';

        $plans = RatePlan::query()
            ->with(['roomType:id,name,code', 'parent:id,name,code', 'cancellationPolicy:id,name'])
            ->when(is_string($filters['search'] ?? null) ? trim($filters['search']) : '', function (Builder $query, string $search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $query) => $query->whereLike('name', $like)->orWhereLike('code', $like));
            })
            ->when(ctype_digit((string) ($filters['room_type_id'] ?? '')), fn (Builder $query) => $query->where('room_type_id', (int) $filters['room_type_id']))
            ->when(in_array($filters['status'] ?? null, ['active', 'inactive'], true), fn (Builder $query) => $query->where('is_active', $filters['status'] === 'active'))
            ->when($sort, fn (Builder $query) => $query->orderBy($sort, $dir), fn (Builder $query) => $query->orderBy('room_type_id')->orderBy('sort_order')->orderBy('name'))
            ->orderBy('id')
            ->paginate($perPage['size'])
            ->withQueryString()
            ->through(fn (RatePlan $plan): array => [
                'id' => $plan->id,
                'name' => $plan->name,
                'code' => $plan->code,
                'room_type' => ['id' => $plan->roomType->id, 'name' => $plan->roomType->name, 'code' => $plan->roomType->code],
                'meal_plan' => $plan->meal_plan->value,
                'meal_plan_label' => $plan->meal_plan->label(),
                'pricing_mode' => $plan->pricing_mode->value,
                'base_price' => $plan->base_price,
                'weekend_price' => $plan->weekend_price,
                'parent' => $plan->parent ? ['name' => $plan->parent->name, 'code' => $plan->parent->code] : null,
                'derived_adjust_type' => $plan->derived_adjust_type?->value,
                'derived_adjust_value' => $plan->derived_adjust_value,
                'cancellation_policy' => $plan->cancellationPolicy?->name,
                'sell_on_channels' => $plan->sell_on_channels,
                'is_active' => $plan->is_active,
                'updated_at' => $plan->updated_at?->toIso8601String(),
            ]);

        return Inertia::render('RatePlans/Index', [
            'plans' => $plans,
            'filters' => (object) $filters,
            'perPage' => $perPage,
            'roomTypeOptions' => RoomType::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'code'])
                ->map(fn (RoomType $type): array => ['value' => (string) $type->id, 'label' => "{$type->name} ({$type->code})"])->all(),
            'currency' => $currentHotel->hotel()->currency,
        ]);
    }

    public function create(Request $request, CurrentHotel $currentHotel): Response
    {
        return Inertia::render('RatePlans/Create', [
            ...$this->formOptions($currentHotel, null),
            'defaults' => ['room_type_id' => ctype_digit((string) $request->query('room_type_id')) ? $request->query('room_type_id') : null],
        ]);
    }

    public function store(RatePlanRequest $request): RedirectResponse
    {
        $plan = $this->plans->create($request->validated());

        return redirect()->route('admin.rate-plans.index')->with('success', __('flash.rate_plan_created', ['name' => $plan->name]));
    }

    public function edit(RatePlan $ratePlan, CurrentHotel $currentHotel): Response
    {
        $ratePlan->load('roomType:id,name,code,max_adults');
        $options = RatePlanOccupancyOption::query()->where('rate_plan_id', $ratePlan->id)->orderBy('adults')->get();

        return Inertia::render('RatePlans/Edit', [
            ...$this->formOptions($currentHotel, $ratePlan),
            'plan' => [
                'id' => $ratePlan->id,
                'room_type_id' => $ratePlan->room_type_id,
                'room_type' => ['name' => $ratePlan->roomType->name, 'code' => $ratePlan->roomType->code, 'max_adults' => $ratePlan->roomType->max_adults],
                'name' => $ratePlan->name,
                'code' => $ratePlan->code,
                'meal_plan' => $ratePlan->meal_plan->value,
                'cancellation_policy_id' => $ratePlan->cancellation_policy_id,
                'price_source' => $ratePlan->isDerived() ? 'derived' : 'own',
                'pricing_mode' => $ratePlan->pricing_mode->value,
                'base_price' => $ratePlan->base_price,
                'weekend_price' => $ratePlan->weekend_price,
                'parent_rate_plan_id' => $ratePlan->parent_rate_plan_id,
                'derived_adjust_type' => $ratePlan->derived_adjust_type?->value,
                'derived_adjust_value' => $ratePlan->derived_adjust_value !== null ? rtrim(rtrim($ratePlan->derived_adjust_value, '0'), '.') : null,
                'inherits_restrictions' => $ratePlan->inherits_restrictions,
                'primary_adults' => $options->firstWhere('is_primary', true)?->adults,
                'occupancy_options' => $options->map(fn (RatePlanOccupancyOption $option): array => [
                    'adults' => $option->adults,
                    'adjust_type' => $option->adjust_type?->value,
                    'adjust_value' => $option->adjust_value !== null ? rtrim(rtrim($option->adjust_value, '0'), '.') : null,
                ])->all(),
                'default_min_stay' => $ratePlan->default_min_stay,
                'default_max_stay' => $ratePlan->default_max_stay,
                'default_closed_to_arrival' => $ratePlan->default_closed_to_arrival,
                'default_closed_to_departure' => $ratePlan->default_closed_to_departure,
                'default_stop_sell' => $ratePlan->default_stop_sell,
                'sell_on_channels' => $ratePlan->sell_on_channels,
                'sort_order' => $ratePlan->sort_order,
                'is_active' => $ratePlan->is_active,
                'has_derived' => $ratePlan->children()->exists(),
                'is_mapped_to_channex' => $ratePlan->isMappedToChannex(),
            ],
            'seasonPrices' => RateSeasonPrice::query()->with('season:id,name,first_night,last_night')->where('rate_plan_id', $ratePlan->id)->get()
                ->sortBy(fn (RateSeasonPrice $price) => $price->season->first_night->toDateString())
                ->map(fn (RateSeasonPrice $price): array => [
                    'season' => $price->season->name,
                    'first_night' => $price->season->first_night->toDateString(),
                    'last_night' => $price->season->last_night->toDateString(),
                    'price' => $price->price,
                    'weekend_price' => $price->weekend_price,
                ])->values()->all(),
            'deleteBlockedReason' => $this->plans->deleteBlockedReason($ratePlan),
        ]);
    }

    public function update(RatePlanRequest $request, RatePlan $ratePlan): RedirectResponse
    {
        $this->plans->update($ratePlan, $request->validated());

        return redirect()->route('admin.rate-plans.index')->with('success', __('flash.rate_plan_updated', ['name' => $ratePlan->name]));
    }

    public function destroy(RatePlan $ratePlan): RedirectResponse
    {
        if ($reason = $this->plans->deleteBlockedReason($ratePlan)) {
            return back(303)->with('error', $reason);
        }

        $this->plans->delete($ratePlan);

        return redirect()->route('admin.rate-plans.index')->with('success', __('flash.rate_plan_deleted', ['name' => $ratePlan->name]));
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(CurrentHotel $currentHotel, ?RatePlan $plan): array
    {
        return [
            'currency' => $currentHotel->hotel()->currency,
            'roomTypes' => RoomType::query()->where('is_active', true)->orWhere('id', $plan?->room_type_id)->orderBy('sort_order')->orderBy('name')
                ->get(['id', 'name', 'code', 'max_adults'])
                ->map(fn (RoomType $type): array => ['value' => (string) $type->id, 'label' => "{$type->name} ({$type->code})", 'max_adults' => $type->max_adults])->all(),
            'parentPlans' => RatePlan::query()->whereNull('parent_rate_plan_id')->when($plan, fn (Builder $query) => $query->whereKeyNot($plan->id))
                ->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'code', 'room_type_id', 'pricing_mode'])
                ->map(fn (RatePlan $parent): array => [
                    'value' => (string) $parent->id,
                    'label' => "{$parent->name} ({$parent->code})",
                    'room_type_id' => (string) $parent->room_type_id,
                    'pricing_mode' => $parent->pricing_mode->value,
                ])->all(),
            'cancellationPolicies' => CancellationPolicy::query()->where('is_active', true)->orWhere('id', $plan?->cancellation_policy_id)->orderBy('sort_order')->orderBy('name')
                ->get(['id', 'name'])->map(fn (CancellationPolicy $policy): array => ['value' => (string) $policy->id, 'label' => $policy->name])->all(),
            'mealPlanOptions' => MealPlan::options(),
            'pricingModeOptions' => PricingMode::options(),
            'adjustmentTypeOptions' => AdjustmentType::options(),
        ];
    }
}
