<?php

namespace App\Http\Middleware;

use App\Support\Activity\ActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * A deactivated account is logged out on its next request (FR-1.3), wherever its session is.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->is_active) {
            return $next($request);
        }

        app(ActivityLogger::class)->log('auth.logout_forced', $user, properties: ['reason' => 'deactivated'], actor: $user);

        $request->attributes->set('forced_logout', true);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => __('auth.inactive')], 401);
        }

        return redirect()->route('admin.login')->with('error', __('auth.inactive'));
    }
}
