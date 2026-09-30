<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Hotel;
use App\Models\User;
use App\Notifications\StaffInvitation;
use App\Support\Activity\ActivityLogger;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Staff accounts (FR-1.3, FR-1.4). Accounts are deactivated, never deleted, so the activity log and
 * later financial records keep their author. Changes that could leave the hotel without an admin
 * take a per-hotel lock first, so two admins cannot demote each other at the same moment.
 */
final class StaffUserService
{
    public const ONBOARD_INVITATION = 'invitation';

    public const ONBOARD_TEMPORARY_PASSWORD = 'temporary_password';

    public function __construct(
        private readonly CurrentHotel $currentHotel,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * @param  array{name: string, email: string, roles: list<string>}  $attributes
     */
    public function create(array $attributes, string $onboarding, #[\SensitiveParameter] ?string $temporaryPassword = null): User
    {
        return DB::transaction(function () use ($attributes, $onboarding, $temporaryPassword): User {
            $user = new User;
            $user->forceFill([
                'hotel_id' => $this->currentHotel->id(),
                'name' => $attributes['name'],
                'email' => $attributes['email'],
                'roles' => Role::normalize($attributes['roles']),
                'is_active' => true,
                // An invited user gets an unusable random password until they accept.
                'password' => $onboarding === self::ONBOARD_TEMPORARY_PASSWORD ? $temporaryPassword : Str::password(64),
                'password_changed_at' => null,
            ]);
            $user->save();

            return $user;
        });
    }

    /**
     * Sends the invitation email (72-hour link). Returns the broker status.
     */
    public function sendInvitation(User $user): string
    {
        $status = Password::broker('invites')->sendResetLink(
            ['email' => $user->email],
            function (User $user, string $token): string {
                $user->notify(new StaffInvitation($token));

                return PasswordBroker::RESET_LINK_SENT;
            },
        );

        if ($status === PasswordBroker::RESET_LINK_SENT) {
            $this->activity->log('auth.invitation_sent', $user);
        }

        return $status;
    }

    /**
     * "Send password link": a fresh invitation for someone who never chose a password, otherwise
     * a normal password reset link. Returns the broker status.
     */
    public function sendPasswordLink(User $user): string
    {
        if ($user->password_changed_at === null) {
            return $this->sendInvitation($user);
        }

        return Password::broker('users')->sendResetLink(['email' => $user->email]);
    }

    /**
     * @param  array{name: string, email: string, roles: list<string>}  $attributes
     *
     * @throws ValidationException
     */
    public function update(User $user, array $attributes, User $actor): User
    {
        return DB::transaction(function () use ($user, $attributes, $actor): User {
            $this->lockHotel();
            $user->refresh();

            $roles = Role::normalize($attributes['roles']);
            $keepsAdmin = in_array(Role::Admin, $roles, true);

            if (! $keepsAdmin && $user->hasRole(Role::Admin)) {
                if ($user->is($actor)) {
                    throw ValidationException::withMessages(['roles' => __('users.errors.cannot_remove_own_admin')]);
                }

                if ($user->is_active && $this->activeAdminCount() <= 1) {
                    throw ValidationException::withMessages(['roles' => __('users.errors.last_admin')]);
                }
            }

            $user->fill(['name' => $attributes['name'], 'email' => $attributes['email'], 'roles' => $roles]);
            $user->save();

            return $user;
        });
    }

    /**
     * @throws StaffUserRuleViolation
     */
    public function deactivate(User $user, User $actor): User
    {
        $user = DB::transaction(function () use ($user, $actor): User {
            $this->lockHotel();
            $user->refresh();

            if ($user->is($actor)) {
                throw new StaffUserRuleViolation(__('users.errors.cannot_deactivate_self'));
            }

            if ($user->is_active && $user->hasRole(Role::Admin) && $this->activeAdminCount() <= 1) {
                throw new StaffUserRuleViolation(__('users.errors.last_admin'));
            }

            $user->is_active = false;
            $user->save();

            return $user;
        });

        // Log them out everywhere right away (EnsureUserIsActive also catches any other session).
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
        }

        return $user;
    }

    public function reactivate(User $user): User
    {
        return DB::transaction(function () use ($user): User {
            $user->is_active = true;
            $user->save();

            return $user;
        });
    }

    /**
     * Whether $user could be deactivated by $actor (for the UI; the rules above are what count).
     */
    public function canDeactivate(User $user, User $actor, ?int $activeAdminCount = null): bool
    {
        if ($user->is($actor) || ! $user->is_active) {
            return false;
        }

        return ! $user->hasRole(Role::Admin) || ($activeAdminCount ?? $this->activeAdminCount()) > 1;
    }

    public function activeAdminCount(): int
    {
        return User::query()->inCurrentHotel()->where('is_active', true)->withRole(Role::Admin)->count();
    }

    private function lockHotel(): void
    {
        Hotel::query()->whereKey($this->currentHotel->id())->lockForUpdate()->first();
    }
}
