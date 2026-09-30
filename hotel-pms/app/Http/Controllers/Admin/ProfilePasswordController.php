<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Activity\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/**
 * Change your own password. Other sessions of the user are logged out on their next request
 * (AuthenticateSession); this session stays logged in.
 */
class ProfilePasswordController extends Controller
{
    public function update(Request $request, ActivityLogger $activity): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::defaults()],
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => $validated['password'],
            'password_changed_at' => now(),
        ])->saveQuietly();

        $activity->log('auth.password_changed', $user, actor: $user);

        return redirect()->route('admin.profile.show')->with('success', __('flash.password_changed'));
    }
}
