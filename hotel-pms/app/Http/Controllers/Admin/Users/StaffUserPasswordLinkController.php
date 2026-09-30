<?php

namespace App\Http\Controllers\Admin\Users;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\StaffUserService;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Http\RedirectResponse;
use Throwable;

/**
 * "Send password link": a new invitation for someone who never chose a password, otherwise a
 * password reset link (FR-1.2, FR-1.3). The admin never sees or sets the staff member's password.
 */
class StaffUserPasswordLinkController extends Controller
{
    public function store(User $user, StaffUserService $staff): RedirectResponse
    {
        if (! $user->is_active) {
            return back(303)->with('error', __('users.errors.inactive_no_link'));
        }

        try {
            $status = $staff->sendPasswordLink($user);
        } catch (Throwable $e) {
            report($e);

            return back(303)->with('error', __('flash.password_link_failed', ['name' => $user->name]));
        }

        return match ($status) {
            PasswordBroker::RESET_LINK_SENT => back(303)->with('success', __('flash.password_link_sent', ['name' => $user->name])),
            PasswordBroker::RESET_THROTTLED => back(303)->with('error', __('passwords.throttled')),
            default => back(303)->with('error', __('flash.password_link_failed', ['name' => $user->name])),
        };
    }
}
