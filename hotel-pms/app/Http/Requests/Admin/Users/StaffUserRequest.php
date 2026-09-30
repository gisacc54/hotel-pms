<?php

namespace App\Http\Requests\Admin\Users;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared rules for creating and editing staff accounts (FR-1.3, FR-1.4). Emails are unique across
 * all hotels (they are the login) and compared case-insensitively (citext column).
 */
abstract class StaffUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageUsers);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => is_string($this->email) ? trim($this->email) : $this->email,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function accountRules(?User $ignore = null): array
    {
        $unique = Rule::unique('users', 'email');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:254', $ignore ? $unique->ignore($ignore) : $unique],
            'roles' => ['required', 'array', 'min:1', 'max:'.count(Role::cases())],
            'roles.*' => ['required', 'string', 'distinct', Rule::enum(Role::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'roles.*' => __('validation.attributes.role'),
        ];
    }
}
