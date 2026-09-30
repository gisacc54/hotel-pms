<?php

namespace App\Http\Controllers\Admin\Users;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\StaffUserRuleViolation;
use App\Services\StaffUserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Deactivate / reactivate a staff account (FR-1.3). A deactivated user is logged out at once.
 */
class StaffUserStatusController extends Controller
{
    public function __construct(private readonly StaffUserService $staff) {}

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        try {
            $this->staff->deactivate($user, $request->user());
        } catch (StaffUserRuleViolation $e) {
            return back(303)->with('error', $e->getMessage());
        }

        return back(303)->with('success', __('flash.user_deactivated', ['name' => $user->name]));
    }

    public function reactivate(User $user): RedirectResponse
    {
        $this->staff->reactivate($user);

        return back(303)->with('success', __('flash.user_reactivated', ['name' => $user->name]));
    }
}
