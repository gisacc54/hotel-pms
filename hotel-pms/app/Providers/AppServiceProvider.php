<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\CancellationPolicy;
use App\Models\Extra;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\PaymentMethod;
use App\Models\RatePlan;
use App\Models\RateSeason;
use App\Models\Room;
use App\Models\RoomBlock;
use App\Models\RoomType;
use App\Models\Tax;
use App\Models\User;
use App\Support\Hotel\CurrentHotel;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Queue;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AppServiceProvider extends ServiceProvider
{
    /**
     * The minimum password length (PasswordRule::defaults). Shared with the React forms.
     */
    public const PASSWORD_MIN = 10;

    public function register(): void
    {
        // Scoped: reset per queue job (and per Octane request), so a hotel never leaks across jobs.
        $this->app->scoped(CurrentHotel::class);
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);
        Model::shouldBeStrict(! $this->app->isProduction());
        DB::prohibitDestructiveCommands($this->app->isProduction());

        Relation::enforceMorphMap([
            'hotel' => Hotel::class,
            'user' => User::class,
            'room_type' => RoomType::class,
            'room' => Room::class,
            'room_block' => RoomBlock::class,
            'rate_plan' => RatePlan::class,
            'rate_season' => RateSeason::class,
            'cancellation_policy' => CancellationPolicy::class,
            'tax' => Tax::class,
            'extra' => Extra::class,
            'payment_method' => PaymentMethod::class,
            'guest' => Guest::class,
            'booking' => Booking::class,
            'activity_log' => ActivityLog::class,
        ]);

        $this->registerPermissions();
        $this->configurePasswords();
        $this->configureRateLimiting();
        $this->configureQueueHotelContext();
        $this->configureDevCommands();
    }

    /**
     * One Gate ability per permission (FR-1.5, NFR-7). No Gate::before super-user shortcut, so
     * the PRD §14 matrix in Role::permissions() stays exact. Guests are always denied.
     */
    private function registerPermissions(): void
    {
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user): bool => $user->hasPermission($permission));
        }
    }

    private function configurePasswords(): void
    {
        PasswordRule::defaults(function (): PasswordRule {
            return PasswordRule::min(self::PASSWORD_MIN)
                ->letters()
                ->numbers()
                ->max(72)
                // bcrypt silently truncates after 72 bytes; multibyte characters can pass max(72).
                ->rules([function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && strlen($value) > 72) {
                        $fail(__('validation.password_bytes'));
                    }
                }])
                ->when($this->app->isProduction(), fn (PasswordRule $rule): PasswordRule => $rule->uncompromised());
        });

        // Reset links point at the admin area (the default needs a route named password.reset).
        ResetPassword::createUrlUsing(fn (User $user, string $token): string => route('admin.password.reset', [
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ]));
    }

    private function configureRateLimiting(): void
    {
        // Per IP, on top of the per email+IP limit in LoginRequest (NFR-8). Answers with a form
        // error rather than a 429 page.
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(20)
            ->by('login|'.$request->ip())
            ->response(fn (Request $request, array $headers) => back()
                ->withErrors(['email' => __('auth.throttle_ip')])
                ->withHeaders($headers)));

        RateLimiter::for('password-email', fn (Request $request): Limit => Limit::perMinute(5)
            ->by('password-email|'.$request->ip())
            ->response(fn () => back()->with('status', __('passwords.sent_generic'))));
    }

    /**
     * Queued jobs run for the hotel they were dispatched for: its id is stamped into the payload
     * and restored before the job is unserialized (the worker has already reset scoped instances).
     */
    private function configureQueueHotelContext(): void
    {
        Queue::createPayloadUsing(function (): array {
            $currentHotel = $this->app->make(CurrentHotel::class);

            return ['hotel_id' => $currentHotel->check() ? $currentHotel->id() : null];
        });

        Event::listen(function (JobProcessing $event): void {
            $hotelId = $event->job->payload()['hotel_id'] ?? null;

            // A sync job runs inside the dispatching request, which already has its hotel.
            if ($hotelId !== null && $event->connectionName !== 'sync') {
                $this->app->make(CurrentHotel::class)->set((int) $hotelId);
            }
        });
    }

    /**
     * `composer run dev`: listen on the channex queue too and run the scheduler locally.
     */
    private function configureDevCommands(): void
    {
        if (! $this->app->environment('local')) {
            return;
        }

        DevCommands::artisan('queue:listen --queue=channex,default --tries=1 --timeout=0', 'queue');
        DevCommands::artisan('schedule:work', 'scheduler');
    }
}
