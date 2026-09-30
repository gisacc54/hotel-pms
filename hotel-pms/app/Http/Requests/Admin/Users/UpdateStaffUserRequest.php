<?php

namespace App\Http\Requests\Admin\Users;

use App\Models\User;

class UpdateStaffUserRequest extends StaffUserRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->route('user');

        return $this->accountRules($user);
    }
}
