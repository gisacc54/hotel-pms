<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CancellationFeeType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CancellationPolicies\CancellationPolicyRequest;
use App\Models\CancellationPolicy;
use App\Support\Hotel\CurrentHotel;
use App\Support\PerPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cancellation policies (FR-2.9). Admin and Manager (rate_plans.manage). A policy used by rate
 * plans cannot be deleted; deactivate it instead.
 */
class CancellationPolicyController extends Controller
{
    private const FIELDS = ['name', 'description', 'free_until_days_before', 'fee_type', 'fee_percent', 'fee_amount', 'sort_order', 'is_active'];

    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'status', PerPage::KEY]);
        $perPage = PerPage::control($request, 25);

        $policies = CancellationPolicy::query()
            ->withCount('ratePlans')
            ->when(is_string($filters['search'] ?? null) ? trim($filters['search']) : '', fn (Builder $query, string $search) => $query->whereLike('name', '%'.addcslashes($search, '%_\\').'%'))
            ->when(in_array($filters['status'] ?? null, ['active', 'inactive'], true), fn (Builder $query) => $query->where('is_active', $filters['status'] === 'active'))
            ->orderBy('sort_order')->orderBy('name')->orderBy('id')
            ->paginate($perPage['size'])
            ->withQueryString()
            ->through(fn (CancellationPolicy $policy): array => [
                ...$this->present($policy),
                'rate_plans_count' => $policy->rate_plans_count,
            ]);

        return Inertia::render('CancellationPolicies/Index', [
            'policies' => $policies,
            'filters' => (object) $filters,
            'perPage' => $perPage,
        ]);
    }

    public function create(CurrentHotel $currentHotel): Response
    {
        return Inertia::render('CancellationPolicies/Create', [
            'feeTypeOptions' => CancellationFeeType::options(),
            'currency' => $currentHotel->hotel()->currency,
        ]);
    }

    public function store(CancellationPolicyRequest $request): RedirectResponse
    {
        $policy = DB::transaction(fn () => CancellationPolicy::query()->create(Arr::only($request->validated(), self::FIELDS)));

        return redirect()->route('admin.cancellation-policies.index')->with('success', __('flash.cancellation_policy_created', ['name' => $policy->name]));
    }

    public function edit(CancellationPolicy $cancellationPolicy, CurrentHotel $currentHotel): Response
    {
        return Inertia::render('CancellationPolicies/Edit', [
            'policy' => $this->present($cancellationPolicy),
            'feeTypeOptions' => CancellationFeeType::options(),
            'currency' => $currentHotel->hotel()->currency,
            'deleteBlockedReason' => $this->deleteBlockedReason($cancellationPolicy),
        ]);
    }

    public function update(CancellationPolicyRequest $request, CancellationPolicy $cancellationPolicy): RedirectResponse
    {
        DB::transaction(fn () => $cancellationPolicy->update(Arr::only($request->validated(), self::FIELDS)));

        return redirect()->route('admin.cancellation-policies.index')->with('success', __('flash.cancellation_policy_updated', ['name' => $cancellationPolicy->name]));
    }

    public function destroy(CancellationPolicy $cancellationPolicy): RedirectResponse
    {
        if ($reason = $this->deleteBlockedReason($cancellationPolicy)) {
            return back(303)->with('error', $reason);
        }

        DB::transaction(fn () => $cancellationPolicy->delete());

        return redirect()->route('admin.cancellation-policies.index')->with('success', __('flash.cancellation_policy_deleted', ['name' => $cancellationPolicy->name]));
    }

    private function deleteBlockedReason(CancellationPolicy $policy): ?string
    {
        return $policy->ratePlans()->exists() ? __('cancellation_policies.errors.in_use') : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(CancellationPolicy $policy): array
    {
        return [
            'id' => $policy->id,
            'name' => $policy->name,
            'description' => $policy->description,
            'free_until_days_before' => $policy->free_until_days_before,
            'fee_type' => $policy->fee_type->value,
            'fee_percent' => $policy->fee_percent,
            'fee_amount' => $policy->fee_amount,
            'sort_order' => $policy->sort_order,
            'is_active' => $policy->is_active,
        ];
    }
}
