<?php

namespace Tests\Unit\Auth;

use App\Enums\Permission;
use App\Enums\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * FR-1.4 / FR-1.5, PRD §14. The expected matrix below is a literal transcription of the PRD table,
 * written independently of Role::permissions(), so any drift between code and PRD fails here.
 */
class RolePermissionMatrixTest extends TestCase
{
    /**
     * permission value => roles that have it (Adm, Mgr, Rec, HK, Acc).
     *
     * @var array<string, list<string>>
     */
    private const MATRIX = [
        'hotel_settings.manage' => ['admin'],
        'users.manage' => ['admin'],
        'taxes.manage' => ['admin'],
        'channex.manage' => ['admin'],
        'room_types.manage' => ['admin', 'manager'],
        'rooms.manage' => ['admin', 'manager'],
        'rate_plans.manage' => ['admin', 'manager'],
        'rates.manage' => ['admin', 'manager'],
        'calendar.view' => ['admin', 'manager', 'receptionist', 'accountant'],
        'bookings.view' => ['admin', 'manager', 'receptionist', 'accountant'],
        'bookings.manage' => ['admin', 'manager', 'receptionist'],
        'bookings.cancel' => ['admin', 'manager', 'receptionist'],
        'bookings.cancel_without_reason' => ['admin', 'manager'],
        'front_desk.check_in_out' => ['admin', 'manager', 'receptionist'],
        'front_desk.check_out_with_balance' => ['admin', 'manager'],
        'front_desk.override_room_status' => ['admin', 'manager'],
        'guests.view_id_documents' => ['admin', 'manager', 'receptionist'],
        'guests.merge' => ['admin', 'manager'],
        'payments.record' => ['admin', 'manager', 'receptionist', 'accountant'],
        'payments.reverse' => ['admin', 'manager', 'accountant'],
        'payments.refund' => ['admin', 'manager', 'accountant'],
        'discounts.give' => ['admin', 'manager', 'receptionist'],
        'discounts.give_above_limit' => ['admin', 'manager'],
        'housekeeping.update_room_status' => ['admin', 'manager', 'receptionist', 'housekeeping'],
        'reports.view' => ['admin', 'manager', 'accountant'],
        'reports.view_daily_lists' => ['admin', 'manager', 'receptionist', 'accountant'],
        'activity_log.view' => ['admin', 'manager', 'accountant'],
    ];

    /**
     * @return iterable<string, array{Role, Permission, bool}>
     */
    public static function matrix(): iterable
    {
        foreach (Role::cases() as $role) {
            foreach (Permission::cases() as $permission) {
                yield "{$role->value} / {$permission->value}" => [
                    $role,
                    $permission,
                    in_array($role->value, self::MATRIX[$permission->value] ?? [], true),
                ];
            }
        }
    }

    #[DataProvider('matrix')]
    public function test_each_role_has_exactly_the_prd_permissions(Role $role, Permission $permission, bool $expected): void
    {
        $this->assertSame($expected, in_array($permission, $role->permissions(), true));
    }

    public function test_the_transcription_covers_every_permission(): void
    {
        $this->assertEqualsCanonicalizing(
            array_map(fn (Permission $permission): string => $permission->value, Permission::cases()),
            array_keys(self::MATRIX),
        );
    }

    public function test_permission_counts_per_role(): void
    {
        $this->assertCount(27, Permission::cases());
        $this->assertCount(27, Role::Admin->permissions());
        $this->assertCount(23, Role::Manager->permissions());
        $this->assertCount(10, Role::Receptionist->permissions());
        $this->assertCount(1, Role::Housekeeping->permissions());
        $this->assertCount(8, Role::Accountant->permissions());
    }

    public function test_normalize_orders_and_deduplicates_roles(): void
    {
        $this->assertSame(
            [Role::Admin, Role::Receptionist],
            Role::normalize(['receptionist', Role::Admin, 'receptionist', 'nonsense']),
        );
    }
}
