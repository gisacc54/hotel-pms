<?php

namespace App\Http\Controllers\Admin\Setup;

use App\Enums\TaxBasis;
use App\Enums\TaxCalculation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Setup\TaxRequest;
use App\Models\Tax;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Taxes and levies (FR-2.10). Admin only (taxes.manage, PRD §14). Changes are logged; the
 * calendar shows prices with tax straight away.
 */
class TaxController extends Controller
{
    private const FIELDS = ['name', 'calculation', 'rate', 'amount', 'basis', 'is_inclusive', 'applies_to_rooms', 'applies_to_extras', 'sort_order', 'is_active'];

    public function index(CurrentHotel $currentHotel): Response
    {
        return Inertia::render('Taxes/Index', [
            'taxes' => Tax::query()->orderBy('sort_order')->orderBy('name')->get()->map(fn (Tax $tax): array => $this->present($tax))->all(),
            'currency' => $currentHotel->hotel()->currency,
        ]);
    }

    public function create(CurrentHotel $currentHotel): Response
    {
        return Inertia::render('Taxes/Create', $this->options($currentHotel));
    }

    public function store(TaxRequest $request): RedirectResponse
    {
        $tax = DB::transaction(fn () => Tax::query()->create(Arr::only($request->validated(), self::FIELDS)));

        return redirect()->route('admin.taxes.index')->with('success', __('flash.tax_created', ['name' => $tax->name]));
    }

    public function edit(Tax $tax, CurrentHotel $currentHotel): Response
    {
        return Inertia::render('Taxes/Edit', [...$this->options($currentHotel), 'tax' => $this->present($tax)]);
    }

    public function update(TaxRequest $request, Tax $tax): RedirectResponse
    {
        DB::transaction(fn () => $tax->update(Arr::only($request->validated(), self::FIELDS)));

        return redirect()->route('admin.taxes.index')->with('success', __('flash.tax_updated', ['name' => $tax->name]));
    }

    public function destroy(Tax $tax): RedirectResponse
    {
        DB::transaction(fn () => $tax->delete());

        return redirect()->route('admin.taxes.index')->with('success', __('flash.tax_deleted', ['name' => $tax->name]));
    }

    /**
     * @return array<string, mixed>
     */
    private function options(CurrentHotel $currentHotel): array
    {
        return [
            'calculationOptions' => TaxCalculation::options(),
            'basisOptions' => TaxBasis::options(),
            'currency' => $currentHotel->hotel()->currency,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Tax $tax): array
    {
        return [
            'id' => $tax->id,
            'name' => $tax->name,
            'calculation' => $tax->calculation->value,
            'rate' => $tax->rate,
            'amount' => $tax->amount,
            'basis' => $tax->basis?->value,
            'basis_label' => $tax->basis?->label(),
            'is_inclusive' => $tax->is_inclusive,
            'applies_to_rooms' => $tax->applies_to_rooms,
            'applies_to_extras' => $tax->applies_to_extras,
            'sort_order' => $tax->sort_order,
            'is_active' => $tax->is_active,
        ];
    }
}
