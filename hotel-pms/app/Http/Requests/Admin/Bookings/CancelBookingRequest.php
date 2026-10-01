<?php

namespace App\Http\Requests\Admin\Bookings;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cancel a booking (FR-4.8) or mark it no-show (FR-4.14). Staff without
 * bookings.cancel_without_reason (receptionists) must give a reason; the fee may be waived.
 */
class CancelBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::CancelBookings);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'reason' => is_string($this->reason) && trim($this->reason) !== '' ? trim($this->reason) : null,
            'waive_fee' => $this->boolean('waive_fee'),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => [Rule::requiredIf(fn (): bool => $this->requiresReason()), 'nullable', 'string', 'max:500'],
            'waive_fee' => ['boolean'],
        ];
    }

    /**
     * No-shows need no reason: the guest did not come.
     */
    private function requiresReason(): bool
    {
        return $this->route()?->getName() === 'admin.bookings.cancel' && ! $this->user()?->can(Permission::CancelBookingsWithoutReason);
    }
}
