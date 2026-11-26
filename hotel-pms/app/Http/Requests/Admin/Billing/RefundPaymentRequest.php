<?php

namespace App\Http\Requests\Admin\Billing;

use App\Enums\Permission;
use App\Models\Payment;
use App\Rules\MoneyAmount;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A refund against a payment (FR-7.11): an amount in the payment's currency and a reason.
 */
class RefundPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::RefundPayments);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var Payment $payment */
        $payment = $this->route('payment');

        return [
            'amount' => ['required', MoneyAmount::positive($payment->currency)],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
