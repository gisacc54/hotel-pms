<?php

namespace App\Enums;

/**
 * Every action the PRD's role table (§14) controls. The string values are a stable contract:
 * routes (`can:`), the React UI (`auth.permissions`) and tests use them.
 *
 * PRD actions §14 does not name map onto these defaults:
 * FR-2.12 payment methods, FR-2.13 second currency and FR-2.14 receipt settings → ManageHotelSettings;
 * FR-2.9 cancellation policies and FR-2.11 extras → ManageRatePlans; FR-7.2 posting extras → ManageBookings;
 * FR-8.3 housekeeping list → UpdateRoomStatus; IR-4.1 sync log → ManageChannex.
 *
 * Added in Milestone 3: ViewBookings (see bookings and guests), ViewIdDocuments (reveal guest ID
 * numbers, NFR-10), MergeGuests (FR-6.4) and OverrideRoomStatus (check in to a room that is not
 * clean or is blocked, FR-5.3).
 */
enum Permission: string
{
    case ManageHotelSettings = 'hotel_settings.manage';
    case ManageUsers = 'users.manage';
    case ManageTaxes = 'taxes.manage';
    case ManageChannex = 'channex.manage';
    case ManageRoomTypes = 'room_types.manage';
    case ManageRooms = 'rooms.manage';
    case ManageRatePlans = 'rate_plans.manage';
    case ManageRates = 'rates.manage';
    case ViewCalendar = 'calendar.view';
    case ViewBookings = 'bookings.view';
    case ManageBookings = 'bookings.manage';
    case CancelBookings = 'bookings.cancel';
    case CancelBookingsWithoutReason = 'bookings.cancel_without_reason';
    case CheckInOut = 'front_desk.check_in_out';
    case CheckOutWithBalance = 'front_desk.check_out_with_balance';
    case OverrideRoomStatus = 'front_desk.override_room_status';
    case ViewIdDocuments = 'guests.view_id_documents';
    case MergeGuests = 'guests.merge';
    case RecordPayments = 'payments.record';
    case ReversePayments = 'payments.reverse';
    case RefundPayments = 'payments.refund';
    case GiveDiscounts = 'discounts.give';
    case GiveDiscountsAboveLimit = 'discounts.give_above_limit';
    case UpdateRoomStatus = 'housekeeping.update_room_status';
    case ViewReports = 'reports.view';
    case ViewDailyLists = 'reports.view_daily_lists';
    case ViewActivityLog = 'activity_log.view';

    public function label(): string
    {
        return __('enums.permission.'.$this->value);
    }
}
