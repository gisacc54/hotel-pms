<?php

namespace App\Enums;

/**
 * Staff roles (FR-1.4). A user may hold several; their permissions are the union.
 * permissions() is the single source of the PRD §14 matrix. Admin gets every permission;
 * every other role is an explicit list, so a new Admin-only permission cannot leak to them.
 */
enum Role: string
{
    case Admin = 'admin';
    case Manager = 'manager';
    case Receptionist = 'receptionist';
    case Housekeeping = 'housekeeping';
    case Accountant = 'accountant';

    /**
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => Permission::cases(),
            self::Manager => [
                Permission::ManageRoomTypes,
                Permission::ManageRooms,
                Permission::ManageRatePlans,
                Permission::ManageRates,
                Permission::ViewCalendar,
                Permission::ViewBookings,
                Permission::ManageBookings,
                Permission::CancelBookings,
                Permission::CancelBookingsWithoutReason,
                Permission::CheckInOut,
                Permission::CheckOutWithBalance,
                Permission::OverrideRoomStatus,
                Permission::ViewIdDocuments,
                Permission::MergeGuests,
                Permission::RecordPayments,
                Permission::ReversePayments,
                Permission::RefundPayments,
                Permission::GiveDiscounts,
                Permission::GiveDiscountsAboveLimit,
                Permission::UpdateRoomStatus,
                Permission::ViewReports,
                Permission::ViewDailyLists,
                Permission::ViewActivityLog,
            ],
            self::Receptionist => [
                Permission::ViewCalendar,
                Permission::ViewBookings,
                Permission::ManageBookings,
                Permission::CancelBookings,
                Permission::CheckInOut,
                Permission::ViewIdDocuments,
                Permission::RecordPayments,
                Permission::GiveDiscounts,
                Permission::UpdateRoomStatus,
                Permission::ViewDailyLists,
            ],
            self::Housekeeping => [
                Permission::UpdateRoomStatus,
            ],
            self::Accountant => [
                Permission::ViewCalendar,
                Permission::ViewBookings,
                Permission::RecordPayments,
                Permission::ReversePayments,
                Permission::RefundPayments,
                Permission::ViewReports,
                Permission::ViewDailyLists,
                Permission::ViewActivityLog,
            ],
        };
    }

    public function label(): string
    {
        return __('enums.role.'.$this->value);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $role): array => ['value' => $role->value, 'label' => $role->label()], self::cases());
    }

    /**
     * Roles as a clean, ordered list of unique cases (the order of cases()), so a stored role set
     * is always a JSON array and re-saving the same roles never logs a change.
     *
     * @param  iterable<self|string>  $roles
     * @return list<self>
     */
    public static function normalize(iterable $roles): array
    {
        $values = [];

        foreach ($roles as $role) {
            $values[] = $role instanceof self ? $role->value : (string) $role;
        }

        return array_values(array_filter(self::cases(), fn (self $role): bool => in_array($role->value, $values, true)));
    }
}
