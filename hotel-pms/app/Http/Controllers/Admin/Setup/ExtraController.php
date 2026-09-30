<?php

namespace App\Http\Controllers\Admin\Setup;

use App\Enums\ExtraPricingMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Setup\ExtraRequest;
use App\Models\Extra;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Extras (FR-2.11), e.g. breakfast or airport transfer. Admin and Manager (rate_plans.manage).
 * Charged to folios from Milestone 4.
 */
class ExtraController extends Controller
{
    private const FIELDS = ['name', 'description', 'price', 'pricing_mode', 'sort_order', 'is_active'];

    public function index(CurrentHotel $currentHotel): Response
    {
        return Inertia::render('Extras/Index', [
            'extras' => Extra::query()->orderBy('sort_order')->orderBy('name')->get()->map(fn (Extra $extra): array => $this->present($extra))->all(),
            'currency' => $currentHotel->hotel()->currency,
        ]);
    }

    public function create(CurrentHotel $currentHotel): Response
    {
        return Inertia::render('Extras/Create', ['pricingModeOptions' => ExtraPricingMode::options(), 'currency' => $currentHotel->hotel()->currency]);
    }

    public function store(ExtraRequest $request): RedirectResponse
    {
        $extra = DB::transaction(fn () => Extra::query()->create(Arr::only($request->validated(), self::FIELDS)));

        return redirect()->route('admin.extras.index')->with('success', __('flash.extra_created', ['name' => $extra->name]));
    }

    public function edit(Extra $extra, CurrentHotel $currentHotel): Response
    {
        return Inertia::render('Extras/Edit', [
            'extra' => $this->present($extra),
            'pricingModeOptions' => ExtraPricingMode::options(),
            'currency' => $currentHotel->hotel()->currency,
        ]);
    }

    public function update(ExtraRequest $request, Extra $extra): RedirectResponse
    {
        DB::transaction(fn () => $extra->update(Arr::only($request->validated(), self::FIELDS)));

        return redirect()->route('admin.extras.index')->with('success', __('flash.extra_updated', ['name' => $extra->name]));
    }

    public function destroy(Extra $extra): RedirectResponse
    {
        DB::transaction(fn () => $extra->delete());

        return redirect()->route('admin.extras.index')->with('success', __('flash.extra_deleted', ['name' => $extra->name]));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Extra $extra): array
    {
        return [
            'id' => $extra->id,
            'name' => $extra->name,
            'description' => $extra->description,
            'price' => $extra->price,
            'pricing_mode' => $extra->pricing_mode->value,
            'pricing_mode_label' => $extra->pricing_mode->label(),
            'sort_order' => $extra->sort_order,
            'is_active' => $extra->is_active,
        ];
    }
}
