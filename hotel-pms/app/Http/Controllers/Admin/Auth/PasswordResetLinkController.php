<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Forgot password" (FR-1.2). The reply is the same whether or not an active account exists,
 * and the email is sent after the response (defer), so neither the text nor the response time
 * reveals which emails have accounts.
 */
class PasswordResetLinkController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
        ]);

        Password::broker('users')->sendResetLink(
            ['email' => $request->string('email')->toString(), 'is_active' => true],
            function (User $user, string $token): string {
                defer(fn () => $user->sendPasswordResetNotification($token));
                event(new PasswordResetLinkSent($user));

                return PasswordBroker::RESET_LINK_SENT;
            },
        );

        return back()->with('status', __('passwords.sent_generic'));
    }
}
