<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Providers\AppServiceProvider;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The logged-in user's own account: details and password change. Users with a temporary password
 * are sent here until they choose their own (EnsurePasswordChanged).
 */
class ProfileController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Profile/Show', [
            'account' => [
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->roleOptions(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'password_changed_at' => $user->password_changed_at?->toIso8601String(),
                'must_change_password' => $user->password_changed_at === null,
            ],
            'passwordMin' => AppServiceProvider::PASSWORD_MIN,
        ]);
    }
}
