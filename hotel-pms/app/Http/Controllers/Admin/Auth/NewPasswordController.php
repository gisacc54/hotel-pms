<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Auth\NewPasswordRequest;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Support\Activity\ActivityLogger;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Choose a password from an emailed link: a password reset (`users` broker, FR-1.2) or a staff
 * invitation (`invites` broker, FR-1.3). The broker comes from the route defaults; the page is
 * told where to post because each mode has its own token table.
 */
class NewPasswordController extends Controller
{
    public function create(Request $request, string $token, string $broker = 'users'): Response
    {
        $mode = $broker === 'invites' ? 'invitation' : 'reset';

        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => $request->string('email')->toString(),
            'mode' => $mode,
            'submitUrl' => route($mode === 'invitation' ? 'admin.invitation.store' : 'admin.password.store'),
            'passwordMin' => AppServiceProvider::PASSWORD_MIN,
        ]);
    }

    public function store(NewPasswordRequest $request, string $broker = 'users'): RedirectResponse
    {
        $isInvitation = $broker === 'invites';

        $status = Password::broker($broker)->reset(
            [...$request->only('email', 'password', 'password_confirmation', 'token'), 'is_active' => true],
            function (User $user, string $password) use ($isInvitation): void {
                $user->forceFill([
                    'password' => $password,
                    'password_changed_at' => now(),
                    'remember_token' => null,
                ])->saveQuietly();

                event(new PasswordReset($user));

                app(ActivityLogger::class)->log($isInvitation ? 'auth.invitation_accepted' : 'auth.password_reset', $user, actor: $user);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            // One message for an unknown account and a bad or expired token: no account enumeration.
            throw ValidationException::withMessages(['email' => __('passwords.token')]);
        }

        return redirect()->route('admin.login')
            ->with('success', __($isInvitation ? 'passwords.invitation_accepted' : 'passwords.reset'));
    }
}
