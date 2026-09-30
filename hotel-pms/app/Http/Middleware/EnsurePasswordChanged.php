<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A user with an admin-set temporary password (password_changed_at is NULL) must choose their own
 * password before using anything else. Only the profile page, the password change and logout stay
 * open to them.
 */
class EnsurePasswordChanged
{
    /**
     * @var list<string>
     */
    private const ALLOWED_ROUTES = ['admin.profile.show', 'admin.profile.password.update', 'admin.logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->password_changed_at !== null || $request->routeIs(...self::ALLOWED_ROUTES)) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => __('auth.password_change_required')], 403);
        }

        return redirect()->route('admin.profile.show')->with('status', __('auth.password_change_required'));
    }
}
