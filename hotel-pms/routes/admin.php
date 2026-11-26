<?php

use App\Enums\Permission;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\Auth\NewPasswordController;
use App\Http\Controllers\Admin\Auth\PasswordResetLinkController;
use App\Http\Controllers\Admin\Billing\BillController;
use App\Http\Controllers\Admin\Billing\ChargeController;
use App\Http\Controllers\Admin\Billing\FolioController;
use App\Http\Controllers\Admin\Billing\InvoiceController;
use App\Http\Controllers\Admin\Billing\OtaPayoutController;
use App\Http\Controllers\Admin\Billing\PaymentController;
use App\Http\Controllers\Admin\Billing\ReceiptController;
use App\Http\Controllers\Admin\Bookings\BookingCancellationController;
use App\Http\Controllers\Admin\Bookings\BookingChangeController;
use App\Http\Controllers\Admin\Bookings\BookingConfirmationController;
use App\Http\Controllers\Admin\Bookings\BookingController;
use App\Http\Controllers\Admin\Bookings\QuoteController;
use App\Http\Controllers\Admin\Bookings\RoomAssignmentController;
use App\Http\Controllers\Admin\Bookings\StayController;
use App\Http\Controllers\Admin\CalendarController;
use App\Http\Controllers\Admin\CancellationPolicyController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\Guests\GuestController;
use App\Http\Controllers\Admin\Guests\GuestDocumentController;
use App\Http\Controllers\Admin\Guests\GuestMergeController;
use App\Http\Controllers\Admin\Guests\GuestSearchController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\ProfilePasswordController;
use App\Http\Controllers\Admin\RatePlanController;
use App\Http\Controllers\Admin\Reports\EndOfDayController;
use App\Http\Controllers\Admin\Reports\OtaPayoutReportController;
use App\Http\Controllers\Admin\RoomBlockController;
use App\Http\Controllers\Admin\RoomChartController;
use App\Http\Controllers\Admin\RoomController;
use App\Http\Controllers\Admin\RoomStatusController;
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

        Route::patch('rooms/{room}/housekeeping', RoomStatusController::class)
            ->whereNumber('room')
            ->middleware('can:'.Permission::UpdateRoomStatus->value)
            ->name('rooms.housekeeping');

        Route::get('room-chart', RoomChartController::class)
            ->middleware('can:'.Permission::ViewBookings->value)
            ->name('room_chart.index');

        Route::get('calendar', [CalendarController::class, 'index'])
            ->middleware('can:'.Permission::ViewCalendar->value)
            ->name('calendar.index');

        Route::middleware('can:'.Permission::ManageRates->value)->group(function (): void {
            Route::post('calendar/changes', [CalendarController::class, 'saveChanges'])->name('calendar.changes');
            Route::post('calendar/bulk', [CalendarController::class, 'bulk'])->name('calendar.bulk');
        });

        // Bookings (FR-4.x): seen with bookings.view, made and changed with bookings.manage,
        // cancelled or marked no-show with bookings.cancel.
        Route::middleware('can:'.Permission::ManageBookings->value)->group(function (): void {
            Route::get('bookings/create', [BookingController::class, 'create'])->name('bookings.create');
            Route::post('bookings', [BookingController::class, 'store'])->name('bookings.store');
            Route::post('bookings/quote', QuoteController::class)->name('bookings.quote');
            Route::post('bookings/{booking}/confirmation', BookingConfirmationController::class)->whereNumber('booking')->name('bookings.confirmation');
            Route::get('bookings/{booking}/edit', [BookingChangeController::class, 'edit'])->whereNumber('booking')->name('bookings.edit');
            Route::put('bookings/{booking}', [BookingChangeController::class, 'update'])->whereNumber('booking')->name('bookings.update');
            Route::patch('bookings/{booking}/details', [BookingChangeController::class, 'details'])->whereNumber('booking')->name('bookings.details');
        });
        Route::middleware('can:'.Permission::ManageBookings->value)->group(function (): void {
            Route::post('booking-rooms/{bookingRoom}/assign', [RoomAssignmentController::class, 'assign'])->whereNumber('bookingRoom')->name('booking_rooms.assign');
            Route::delete('booking-rooms/{bookingRoom}/assignment', [RoomAssignmentController::class, 'unassign'])->whereNumber('bookingRoom')->name('booking_rooms.unassign');
            Route::post('booking-rooms/{bookingRoom}/extend', [RoomAssignmentController::class, 'extend'])->whereNumber('bookingRoom')->name('booking_rooms.extend');
        });
        // Stays (FR-5.2–5.5, FR-5.8): check-in/out, room moves and the registration card.
        Route::middleware('can:'.Permission::CheckInOut->value)->group(function (): void {
            Route::get('bookings/{booking}/check-in', [StayController::class, 'checkInForm'])->whereNumber('booking')->name('bookings.check_in');
            Route::post('bookings/{booking}/check-in', [StayController::class, 'checkIn'])->whereNumber('booking')->name('bookings.check_in.store');
            Route::post('bookings/{booking}/check-out', [StayController::class, 'checkOut'])->whereNumber('booking')->name('bookings.check_out');
            Route::get('bookings/{booking}/registration-card', [StayController::class, 'registrationCard'])->whereNumber('booking')->name('bookings.registration_card');
            Route::post('booking-rooms/{bookingRoom}/move', [RoomAssignmentController::class, 'move'])->whereNumber('bookingRoom')->name('booking_rooms.move');
        });
        Route::middleware('can:'.Permission::CancelBookings->value)->group(function (): void {
            Route::post('bookings/{booking}/cancel', [BookingCancellationController::class, 'cancel'])->whereNumber('booking')->name('bookings.cancel');
            Route::post('bookings/{booking}/no-show', [BookingCancellationController::class, 'noShow'])->whereNumber('booking')->name('bookings.no_show');
        });

        Route::middleware('can:'.Permission::ViewBookings->value)->group(function (): void {
            Route::get('bookings', [BookingController::class, 'index'])->name('bookings.index');
            Route::get('bookings/{booking}', [BookingController::class, 'show'])->whereNumber('booking')->name('bookings.show');
        });

        // Billing (FR-7.x): bills, invoices and receipts are seen with bookings.view; payments and
        // documents need payments.record, refunds payments.refund, corrections payments.reverse,
        // extras and split bills bookings.manage, discounts discounts.give.
        Route::middleware('can:'.Permission::ViewBookings->value)->group(function (): void {
            Route::get('bookings/{booking}/bill', [BillController::class, 'show'])->whereNumber('booking')->name('bookings.bill');
            Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice')->name('invoices.show');
            Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->whereNumber('invoice')->name('invoices.pdf');
            Route::get('payments/{payment}/receipt', [ReceiptController::class, 'show'])->whereNumber('payment')->name('payments.receipt');
            Route::get('payments/{payment}/receipt/pdf', [ReceiptController::class, 'pdf'])->whereNumber('payment')->name('payments.receipt.pdf');
        });
        Route::middleware('can:'.Permission::RecordPayments->value)->group(function (): void {
            Route::post('bookings/{booking}/payments', [PaymentController::class, 'store'])->whereNumber('booking')->name('bookings.payments.store');
            Route::post('folios/{folio}/invoices', [InvoiceController::class, 'store'])->whereNumber('folio')->name('folios.invoices.store');
            Route::post('invoices/{invoice}/email', [InvoiceController::class, 'email'])->whereNumber('invoice')->name('invoices.email');
            Route::post('payments/{payment}/receipt/email', [ReceiptController::class, 'email'])->whereNumber('payment')->name('payments.receipt.email');
            Route::post('bookings/{booking}/ota-payouts', [OtaPayoutController::class, 'store'])->whereNumber('booking')->name('bookings.ota_payouts.store');
        });
        Route::post('payments/{payment}/refund', [PaymentController::class, 'refund'])
            ->whereNumber('payment')
            ->middleware('can:'.Permission::RefundPayments->value)
            ->name('payments.refund');
        Route::middleware('can:'.Permission::ReversePayments->value)->group(function (): void {
            Route::post('payments/{payment}/reverse', [PaymentController::class, 'reverse'])->whereNumber('payment')->name('payments.reverse');
            Route::post('invoices/{invoice}/credit', [InvoiceController::class, 'credit'])->whereNumber('invoice')->name('invoices.credit');
            Route::post('ota-payouts/{payout}/reverse', [OtaPayoutController::class, 'reverse'])->whereNumber('payout')->name('ota_payouts.reverse');
        });
        Route::middleware('can:'.Permission::ManageBookings->value)->group(function (): void {
            Route::post('bookings/{booking}/extras', [ChargeController::class, 'extra'])->whereNumber('booking')->name('bookings.extras.store');
            Route::post('folio-lines/{line}/reverse', [ChargeController::class, 'reverse'])->whereNumber('line')->name('folio_lines.reverse');
            Route::post('folio-lines/{line}/move', [ChargeController::class, 'move'])->whereNumber('line')->name('folio_lines.move');
            Route::post('bookings/{booking}/folios', [FolioController::class, 'store'])->whereNumber('booking')->name('bookings.folios.store');
            Route::put('folios/{folio}', [FolioController::class, 'update'])->whereNumber('folio')->name('folios.update');
            Route::patch('booking-rooms/{bookingRoom}/folio', [FolioController::class, 'route'])->whereNumber('bookingRoom')->name('booking_rooms.folio');
        });
        Route::post('bookings/{booking}/discounts', [ChargeController::class, 'discount'])
            ->whereNumber('booking')
            ->middleware('can:'.Permission::GiveDiscounts->value)
            ->name('bookings.discounts.store');

        // Reports: the end-of-day report is a daily list (FR-9.4); expected OTA payouts (FR-9.7) a report.
        Route::middleware('can:'.Permission::ViewDailyLists->value)->group(function (): void {
            Route::get('reports/end-of-day', [EndOfDayController::class, 'index'])->name('reports.end_of_day');
            Route::get('reports/end-of-day/print', [EndOfDayController::class, 'print'])->name('reports.end_of_day.print');
            Route::get('reports/end-of-day/pdf', [EndOfDayController::class, 'pdf'])->name('reports.end_of_day.pdf');
        });
        Route::get('reports/ota-payouts', [OtaPayoutReportController::class, 'index'])
            ->middleware('can:'.Permission::ViewReports->value)
            ->name('reports.ota_payouts');

        // Guests (FR-6.1–6.5): seen with bookings.view, changed with bookings.manage.
        Route::middleware('can:'.Permission::ManageBookings->value)->group(function (): void {
            Route::get('guests/search', GuestSearchController::class)->name('guests.search');
            Route::get('guests/create', [GuestController::class, 'create'])->name('guests.create');
            Route::post('guests', [GuestController::class, 'store'])->name('guests.store');
            Route::get('guests/{guest}/edit', [GuestController::class, 'edit'])->whereNumber('guest')->name('guests.edit');
            Route::put('guests/{guest}', [GuestController::class, 'update'])->whereNumber('guest')->name('guests.update');
            Route::post('guests/{guest}/documents', [GuestDocumentController::class, 'store'])->name('guests.documents.store');
            Route::patch('guests/{guest}/documents/{document}/verify', [GuestDocumentController::class, 'verify'])->scopeBindings()->name('guests.documents.verify');
        });

        Route::middleware('can:'.Permission::ViewBookings->value)->group(function (): void {
            Route::get('guests', [GuestController::class, 'index'])->name('guests.index');
            Route::get('guests/{guest}', [GuestController::class, 'show'])->whereNumber('guest')->name('guests.show');
        });

        Route::post('guests/{guest}/documents/{document}/reveal', [GuestDocumentController::class, 'reveal'])
            ->scopeBindings()
            ->middleware('can:'.Permission::ViewIdDocuments->value)
            ->name('guests.documents.reveal');

        Route::post('guests/{guest}/merge', [GuestMergeController::class, 'store'])
            ->middleware('can:'.Permission::MergeGuests->value)
            ->name('guests.merge');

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
