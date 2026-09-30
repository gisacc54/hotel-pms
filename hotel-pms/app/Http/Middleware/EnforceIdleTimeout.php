<?php

namespace App\Http\Middleware;

use App\Support\Activity\ActivityLogger;
use App\Support\Hotel\CurrentHotel;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs staff out after the hotel's idle timeout (FR-1.6), set per hotel in Hotel settings.
 * SESSION_LIFETIME is the upper bound (the session itself expires then). Background polls that send
 * the X-PMS-Background header do not count as activity, so an open tab cannot keep a session alive.
 */
class EnforceIdleTimeout
{
    public const SESSION_KEY = 'auth.last_activity_at';

    public const BACKGROUND_HEADER = 'X-PMS-Background';

    public function __construct(private readonly CurrentHotel $currentHotel) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $now = now()->getTimestamp();
        $minutes = $this->timeoutMinutes();
        $lastActivity = $request->session()->get(self::SESSION_KEY);

        if (is_int($lastActivity) && $now - $lastActivity > $minutes * 60) {
            app(ActivityLogger::class)->log('auth.session_timed_out', $user, properties: ['minutes' => $minutes], actor: $user);

            $request->attributes->set('forced_logout', true);
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            Inertia::clearHistory();

            $message = __('auth.idle_logout', ['minutes' => $minutes]);

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $message], 401);
            }

            // Only GET pages are remembered as the "intended" URL: replaying a POST after login would fail.
            $redirect = $request->isMethod('GET') ? redirect()->guest(route('admin.login')) : redirect()->route('admin.login');

            return $redirect->with('status', $message);
        }

        if ($lastActivity === null || ! $request->headers->has(self::BACKGROUND_HEADER)) {
            $request->session()->put(self::SESSION_KEY, $now);
        }

        return $next($request);
    }

    private function timeoutMinutes(): int
    {
        $configured = (int) $this->currentHotel->hotel()->session_timeout_minutes;

        return min(max($configured, (int) config('pms.session_timeout.min')), (int) config('session.lifetime'));
    }
}
