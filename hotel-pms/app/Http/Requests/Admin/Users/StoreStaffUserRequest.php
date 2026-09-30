<?php

namespace App\Http\Requests\Admin\Users;

use App\Services\StaffUserService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreStaffUserRequest extends StaffUserRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...$this->accountRules(),
            'onboarding' => ['required', Rule::in([StaffUserService::ONBOARD_INVITATION, StaffUserService::ONBOARD_TEMPORARY_PASSWORD])],
            'temporary_password' => [
                Rule::requiredIf($this->input('onboarding') === StaffUserService::ONBOARD_TEMPORARY_PASSWORD),
                'nullable',
                'string',
                Password::defaults(),
            ],
        ];
    }
}
