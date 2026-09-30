<?php

namespace App\Http\Controllers\Admin\Setup;

use App\Enums\PaymentMethodType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Setup\PaymentMethodRequest;
use App\Models\PaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Payment methods (FR-2.12), editable by admins (hotel_settings.manage). Used when recording
 * payments from Milestone 4.
 */
class PaymentMethodController extends Controller
{
    private const FIELDS = ['name', 'type', 'sort_order', 'is_active'];

    public function index(): Response
    {
        return Inertia::render('PaymentMethods/Index', [
            'methods' => PaymentMethod::query()->orderBy('sort_order')->orderBy('name')->get()->map(fn (PaymentMethod $method): array => $this->present($method))->all(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('PaymentMethods/Create', ['typeOptions' => PaymentMethodType::options()]);
    }

    public function store(PaymentMethodRequest $request): RedirectResponse
    {
        $method = DB::transaction(fn () => PaymentMethod::query()->create(Arr::only($request->validated(), self::FIELDS)));

        return redirect()->route('admin.payment-methods.index')->with('success', __('flash.payment_method_created', ['name' => $method->name]));
    }

    public function edit(PaymentMethod $paymentMethod): Response
    {
        return Inertia::render('PaymentMethods/Edit', ['method' => $this->present($paymentMethod), 'typeOptions' => PaymentMethodType::options()]);
    }

    public function update(PaymentMethodRequest $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        DB::transaction(fn () => $paymentMethod->update(Arr::only($request->validated(), self::FIELDS)));

        return redirect()->route('admin.payment-methods.index')->with('success', __('flash.payment_method_updated', ['name' => $paymentMethod->name]));
    }

    public function destroy(PaymentMethod $paymentMethod): RedirectResponse
    {
        DB::transaction(fn () => $paymentMethod->delete());

        return redirect()->route('admin.payment-methods.index')->with('success', __('flash.payment_method_deleted', ['name' => $paymentMethod->name]));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(PaymentMethod $method): array
    {
        return [
            'id' => $method->id,
            'name' => $method->name,
            'type' => $method->type->value,
            'type_label' => $method->type->label(),
            'sort_order' => $method->sort_order,
            'is_active' => $method->is_active,
        ];
    }
}
