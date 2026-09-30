<?php

namespace App\Listeners;

use App\Models\User;
use App\Support\Activity\ActivityLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Writes logins, logouts, failed logins and reset requests to the activity log (FR-1.7).
 * Discovered automatically: each handle* method listens to the event type it declares.
 * Credentials are never read or logged.
 */
class RecordAuthenticationActivity
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function handleLogin(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $event->user->forceFill(['last_login_at' => now()])->saveQuietly();

        $this->activity->log('auth.login', $event->user, actor: $event->user);
    }

    public function handleLogout(Logout $event): void
    {
        // Forced logouts (idle timeout, deactivated account) already wrote their own entry.
        if (! $event->user instanceof User || request()->attributes->get('forced_logout') === true) {
            return;
        }

        $this->activity->log('auth.logout', $event->user, actor: $event->user);
    }

    public function handleFailed(Failed $event): void
    {
        // Unknown emails belong to no hotel; only failures on real accounts are recorded.
        if (! $event->user instanceof User) {
            return;
        }

        $this->activity->log('auth.login_failed', $event->user);
    }

    public function handleLockout(Lockout $event): void
    {
        Log::warning('Login locked out after too many attempts.', [
            'ip' => $event->request->ip(),
            'email_hash' => hash('sha256', Str::lower((string) $event->request->input('email'))),
        ]);
    }

    public function handlePasswordResetLinkSent(PasswordResetLinkSent $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $this->activity->log('auth.password_reset_requested', $event->user);
    }
}
