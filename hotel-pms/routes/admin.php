<?php

use App\Enums\Permission;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\Auth\NewPasswordController;
use App\Http\Controllers\Admin\Auth\PasswordResetLinkController;
use App\Http\Controllers\Admin\CalendarController;
use App\Http\Controllers\Admin\CancellationPolicyController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\ProfilePasswordController;
use App\Http\Controllers\Admin\RatePlanController;
use App\Http\Controllers\Admin\RoomBlockController;
use App\Http\Controllers\Admin\RoomController;
use App\Http\Controllers\Admin\RoomTypeController;
use App\Http\Controllers\Admin\SeasonController;
use App\Http\Controllers\Admin\Settings\HotelLogoController;
use App\Http\Controllers\Admin\Settings\HotelSettingsController;
use App\Http\Controllers\Admin\Setup\ExtraController;
use App\Http\Controllers\Admin\Setup\PaymentMethodController;
use App\Http\Controllers\Admin\Setup\TaxController;
use App\Http\Controllers\Admin\Users\StaffUserController;
use App\Http\Controllers\Admin\Users\StaffUserPasswordLinkController;
use App\Http\Controllers\Admin\Users\StaffUserStatusController;
use Illuminate\Support\Facades\Route;

/*
| The admin area (/admin, route names admin.*). Every authenticated route runs auth → active →
| idle → pw, and each section is limited to its permission on the server (NFR-7); the UI only
| hides links. RouteAuthorizationCoverageTest keeps it that way.
*/

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::middleware('guest')->group(function (): void {
        Route::get('login', [LoginController::class, 'create'])->name('login');
        Route::post('login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');

        Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
        Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:password-email')->name('password.email');

        Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
        Route::post('reset-password', [NewPasswordController::class, 'store'])->name('password.store');

        Route::get('invitation/{token}', [NewPasswordController::class, 'create'])->defaults('broker', 'invites')->name('invitation.show');
        Route::post('invitation', [NewPasswordController::class, 'store'])->defaults('broker', 'invites')->name('invitation.store');
    });

    Route::middleware(['auth', 'active', 'idle', 'pw'])->group(function (): void {
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::get('calendar', [CalendarController::class, 'index'])
            ->middleware('can:'.Permission::ViewCalendar->value)
            ->name('calendar.index');

        Route::middleware('can:'.Permission::ManageRates->value)->group(function (): void {
            Route::post('calendar/changes', [CalendarController::class, 'saveChanges'])->name('calendar.changes');
            Route::post('calendar/bulk', [CalendarController::class, 'bulk'])->name('calendar.bulk');
        });

        Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::put('profile/password', [ProfilePasswordController::class, 'update'])->name('profile.password.update');

        Route::middleware('can:'.Permission::ManageHotelSettings->value)->group(function (): void {
            Route::redirect('settings', '/admin/settings/hotel')->name('settings');
            Route::get('settings/hotel', [HotelSettingsController::class, 'edit'])->name('settings.hotel.edit');
            Route::put('settings/hotel', [HotelSettingsController::class, 'update'])->name('settings.hotel.update');
            Route::post('settings/hotel/logo', [HotelLogoController::class, 'store'])->name('settings.hotel.logo.store');
            Route::delete('settings/hotel/logo', [HotelLogoController::class, 'destroy'])->name('settings.hotel.logo.destroy');
        });

        Route::middleware('can:'.Permission::ManageUsers->value)->group(function (): void {
            Route::resource('users', StaffUserController::class)->except(['show', 'destroy']);
            Route::patch('users/{user}/deactivate', [StaffUserStatusController::class, 'deactivate'])->name('users.deactivate');
            Route::patch('users/{user}/reactivate', [StaffUserStatusController::class, 'reactivate'])->name('users.reactivate');
            Route::post('users/{user}/password-link', [StaffUserPasswordLinkController::class, 'store'])->name('users.password-link');
        });

        Route::resource('room-types', RoomTypeController::class)
            ->except(['show'])
            ->middleware('can:'.Permission::ManageRoomTypes->value);

        Route::middleware('can:'.Permission::ManageRooms->value)->group(function (): void {
            Route::post('rooms/range', [RoomController::class, 'storeRange'])->name('rooms.store-range');
            Route::resource('rooms', RoomController::class)->except(['show']);

            Route::get('room-blocks', [RoomBlockController::class, 'index'])->name('room-blocks.index');
            Route::get('room-blocks/create', [RoomBlockController::class, 'create'])->name('room-blocks.create');
            Route::post('room-blocks', [RoomBlockController::class, 'store'])->name('room-blocks.store');
            Route::patch('room-blocks/{room_block}/release', [RoomBlockController::class, 'release'])->name('room-blocks.release');
        });

        Route::middleware('can:'.Permission::ManageRatePlans->value)->group(function (): void {
            Route::resource('rate-plans', RatePlanController::class)->except(['show']);
            Route::resource('cancellation-policies', CancellationPolicyController::class)->except(['show']);
            Route::resource('extras', ExtraController::class)->except(['show']);
        });

        Route::resource('taxes', TaxController::class)
            ->except(['show'])
            ->middleware('can:'.Permission::ManageTaxes->value);

        Route::resource('payment-methods', PaymentMethodController::class)
            ->except(['show'])
            ->middleware('can:'.Permission::ManageHotelSettings->value);

        Route::resource('seasons', SeasonController::class)
            ->except(['show'])
            ->middleware('can:'.Permission::ManageRates->value);

        Route::get('activity-log', [ActivityLogController::class, 'index'])
            ->middleware('can:'.Permission::ViewActivityLog->value)
            ->name('activity-log.index');

        // Unknown /admin/* URLs get the styled 404 (inside the layout) instead of the plain page.
        Route::fallback(fn () => abort(404))->name('fallback');
    });
});
