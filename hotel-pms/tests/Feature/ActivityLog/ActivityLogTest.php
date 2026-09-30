<?php

namespace Tests\Feature\ActivityLog;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Hotel;
use App\Models\RoomType;
use App\Support\Activity\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Tests\TestCase;

/**
 * FR-1.7: every change is recorded with who, when and from where; secrets never are; entries
 * are append-only (rule 6; the database trigger is covered in SchemaTest).
 */
class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_staff_change_is_logged_with_the_user_the_request_and_its_id(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);

        $response = $this->withHeader('User-Agent', 'PMS-Test-Browser/1.0')
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->post('/admin/room-types', [
                'name' => 'Standard Double', 'code' => 'dbl', 'max_adults' => 2, 'max_children' => 1,
                'max_infants' => 0, 'sort_order' => 1, 'is_active' => true,
            ]);

        $response->assertRedirect('/admin/room-types');
        $log = ActivityLog::query()->where('event', 'room_type.created')->sole();

        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('user', $log->causer_type);
        $this->assertSame($admin->hotel_id, $log->hotel_id);
        $this->assertSame('room_type', $log->subject_type);
        $this->assertSame('Standard Double (DBL)', $log->subject_label);
        $this->assertSame('203.0.113.7', $log->ip_address);
        $this->assertSame('PMS-Test-Browser/1.0', $log->user_agent);
        $this->assertTrue(Str::isUuid($log->request_id));
        $this->assertSame($response->headers->get('X-Request-Id'), $log->request_id);
        $this->assertSame('DBL', $log->new_values['code']);
        $this->assertNull($log->old_values);

        foreach (['id', 'hotel_id', 'created_at', 'updated_at', 'channex_room_type_id'] as $key) {
            $this->assertArrayNotHasKey($key, $log->new_values, $key);
        }
    }

    public function test_an_incoming_request_id_is_never_trusted(): void
    {
        $this->actingAsStaff(Role::Admin);

        $response = $this->withHeader('X-Request-Id', 'forged-id')->get('/admin');

        $this->assertNotSame('forged-id', $response->headers->get('X-Request-Id'));
        $this->assertTrue(Str::isUuid($response->headers->get('X-Request-Id')));
    }

    public function test_secrets_are_never_logged(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);
        $user = $this->staff(Role::Receptionist, ['password' => 'Visible2026x'], $admin->hotel);

        $created = ActivityLog::query()->where('event', 'user.created')->where('subject_id', $user->id)->sole();
        $this->assertSame($admin->id, $created->user_id);
        $this->assertArrayNotHasKey('password', $created->new_values);
        $this->assertArrayNotHasKey('remember_token', $created->new_values);

        $user->forceFill(['password' => 'Another2026x', 'remember_token' => Str::random(60)])->save();

        $this->assertFalse(ActivityLog::query()->where('event', 'user.updated')->where('subject_id', $user->id)->exists());
        $this->assertSame(0, ActivityLog::query()
            ->whereRaw('(new_values::text ilike ? or old_values::text ilike ?)', ['%2026x%', '%2026x%'])
            ->count());
    }

    public function test_updates_touching_only_excluded_attributes_log_nothing(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);
        $roomType = RoomType::factory()->for($admin->hotel)->create();

        $admin->forceFill(['last_login_at' => now(), 'password_changed_at' => now()])->save();
        $this->travel(5)->minutes();
        $roomType->touch();

        $this->assertFalse(ActivityLog::query()->where('event', 'user.updated')->exists());
        $this->assertFalse(ActivityLog::query()->where('event', 'room_type.updated')->exists());
    }

    public function test_an_update_logs_only_the_changed_values_before_and_after(): void
    {
        $admin = $this->actingAsStaff(Role::Manager);
        $roomType = RoomType::factory()->for($admin->hotel)->create(['name' => 'Twin', 'code' => 'TWN', 'max_adults' => 2, 'is_active' => true]);

        $roomType->update(['max_adults' => 3, 'is_active' => false, 'name' => 'Twin']);

        $log = ActivityLog::query()->where('event', 'room_type.updated')->sole();
        $this->assertEqualsCanonicalizing(['max_adults', 'is_active'], array_keys($log->old_values));
        $this->assertEqualsCanonicalizing(['max_adults', 'is_active'], array_keys($log->new_values));
        $this->assertSame([2, true], [$log->old_values['max_adults'], $log->old_values['is_active']]);
        $this->assertSame([3, false], [$log->new_values['max_adults'], $log->new_values['is_active']]);
        $this->assertSame('Twin (TWN)', $log->subject_label);
    }

    public function test_a_rolled_back_change_leaves_no_log_entry(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);

        try {
            DB::transaction(function () use ($admin): void {
                RoomType::factory()->for($admin->hotel)->create(['code' => 'RBK']);

                throw new RuntimeException('Something failed after the insert.');
            });
        } catch (RuntimeException) {
            // expected
        }

        $this->assertFalse(ActivityLog::query()->where('event', 'room_type.created')->exists());
    }

    public function test_work_outside_a_request_is_logged_as_the_system_without_request_details(): void
    {
        $hotel = Hotel::factory()->create();

        $this->inHotel($hotel, fn () => RoomType::factory()->for($hotel)->create(['code' => 'SYS']));

        $log = $this->inHotel($hotel, fn () => ActivityLog::query()->where('event', 'room_type.created')->sole());
        $this->assertNull($log->user_id);
        $this->assertSame('system', $log->causer_type);
        $this->assertNull($log->ip_address);
        $this->assertNull($log->user_agent);
    }

    public function test_entries_cannot_be_changed_or_deleted(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);
        $entry = app(ActivityLogger::class)->log('auth.login', $admin);

        foreach ([fn () => $entry->update(['event' => 'auth.logout']), fn () => $entry->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('An activity log entry was changed.');
            } catch (LogicException) {
                // expected
            }
        }

        $this->assertSame('auth.login', $entry->fresh()->event);
    }
}
