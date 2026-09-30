<?php

namespace Tests\Feature\ActivityLog;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Hotel;
use App\Models\RoomType;
use App\Models\User;
use App\Support\Activity\ActivityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * FR-1.7 activity log screen: filters, hotel-calendar date ranges (rule 4) and newest first.
 * Screen access per role is covered in AccessMatrixTest.
 */
class ActivityLogIndexTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // Fixtures are created in June, outside every window the tests look at.
        $this->travelTo(CarbonImmutable::parse('2026-06-01 12:00:00', 'UTC'));
        $hotel = Hotel::factory()->create(['timezone' => 'Africa/Dar_es_Salaam']);
        $this->admin = $this->actingAsStaff(Role::Admin, ['name' => 'Amina Admin'], $hotel);
    }

    private function entryAt(string $utc, string $event, ?Model $subject = null, ?User $actor = null): ActivityLog
    {
        $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));

        return app(ActivityLogger::class)->log($event, $subject, actor: $actor ?? $this->admin);
    }

    /**
     * @return list<int>
     */
    private function ids(string $query): array
    {
        $ids = null;

        $this->get('/admin/activity-log?'.$query)->assertOk()->assertInertia(function (Assert $page) use (&$ids): void {
            $page->component('ActivityLog/Index')->where('entries.data', function (Collection $entries) use (&$ids): bool {
                $ids = $entries->pluck('id')->all();

                return true;
            });
        });

        return $ids;
    }

    public function test_dates_are_the_hotels_calendar_days(): void
    {
        $lateOn29th = $this->entryAt('2026-09-29 20:59:59', 'auth.login');   // 23:59:59 in Dar es Salaam (UTC+3)
        $earlyOn30th = $this->entryAt('2026-09-29 21:00:00', 'auth.logout'); // 00:00:00 on the 30th
        $this->travelTo(CarbonImmutable::parse('2026-09-30 10:00:00', 'UTC'));

        $this->assertSame([$lateOn29th->id], $this->ids('from=2026-09-29&to=2026-09-29'));
        $this->assertSame([$earlyOn30th->id], $this->ids('from=2026-09-30&to=2026-09-30'));
        $this->assertSame([$earlyOn30th->id, $lateOn29th->id], $this->ids('from=2026-09-30&to=2026-09-29'), 'from/to are swapped when reversed');
    }

    public function test_the_default_window_is_the_last_30_days_of_the_hotel_calendar(): void
    {
        $tooOld = $this->entryAt('2026-09-01 20:59:59', 'auth.login');   // 1 Sep, 23:59:59 local
        $firstDay = $this->entryAt('2026-09-01 21:00:00', 'auth.login'); // 2 Sep, 00:00 local
        $latest = $this->entryAt('2026-09-30 21:30:00', 'auth.logout');  // 1 Oct, 00:30 local; still 30 Sep in UTC

        $this->get('/admin/activity-log')->assertInertia(fn (Assert $page) => $page
            ->where('filters.from', '2026-09-02')
            ->where('filters.to', '2026-10-01')
            ->where('entries.per_page', 25));

        $this->assertSame([$latest->id, $firstDay->id], $this->ids(''));
        $this->assertSame([$latest->id, $firstDay->id], $this->ids('from=2026-02-30&to=not-a-date'), 'invalid dates fall back to the default');
        $this->assertSame([$tooOld->id], $this->ids('from=2026-09-01&to=2026-09-01'), 'it was still 1 September at the hotel');
    }

    public function test_entries_are_newest_first(): void
    {
        $first = $this->entryAt('2026-09-10 08:00:00', 'auth.login');
        $sameInstant = $this->entryAt('2026-09-10 08:00:00', 'auth.logout');
        $newest = $this->entryAt('2026-09-11 08:00:00', 'auth.login');
        $this->travelTo(CarbonImmutable::parse('2026-09-30 10:00:00', 'UTC'));

        $this->assertSame([$newest->id, $sameInstant->id, $first->id], $this->ids('from=2026-09-01&to=2026-09-30'));
    }

    public function test_filters(): void
    {
        $colleague = $this->staff(Role::Receptionist, ['name' => 'Baraka Reception'], $this->admin->hotel);
        $roomType = RoomType::factory()->for($this->admin->hotel)->create(['name' => 'Garden Suite', 'code' => 'GSU']);

        $login = $this->entryAt('2026-09-10 08:00:00', 'auth.login', $colleague, $colleague);
        $changed = $this->entryAt('2026-09-10 09:00:00', 'room_type.updated', $roomType);
        $this->travelTo(CarbonImmutable::parse('2026-09-30 10:00:00', 'UTC'));
        $window = 'from=2026-09-01&to=2026-09-30';

        $this->assertSame([$login->id], $this->ids("{$window}&user_id={$colleague->id}"));
        $this->assertSame([$changed->id], $this->ids("{$window}&event=room_type.updated"));
        $this->assertSame([$changed->id], $this->ids("{$window}&subject_type=room_type"));
        $this->assertSame([$changed->id], $this->ids("{$window}&search=garden"));
        $this->assertSame([], $this->ids("{$window}&search=%25"), 'a % in the search is literal');
        $this->assertSame([$changed->id, $login->id], $this->ids("{$window}&event=bogus&subject_type=secret&user_id=abc"), 'unknown filter values are ignored');

        $this->get("/admin/activity-log?{$window}&event=room_type.updated")->assertInertia(fn (Assert $page) => $page
            ->where('entries.data.0.event_label', __('activity.events.room_type.updated'))
            ->where('entries.data.0.subject_type_label', __('activity.subjects.room_type'))
            ->where('entries.data.0.user.name', 'Amina Admin')
            ->where('eventOptions', fn (Collection $options): bool => $options->pluck('value')->contains('room_type.updated'))
            ->where('userOptions', fn (Collection $options): bool => $options->pluck('label')->all() === ['Amina Admin', 'Baraka Reception']));
    }

    public function test_changes_are_listed_with_readable_field_names(): void
    {
        $roomType = RoomType::factory()->for($this->admin->hotel)->create(['max_adults' => 2]);
        $this->travelTo(CarbonImmutable::parse('2026-09-10 08:00:00', 'UTC'));
        $roomType->update(['max_adults' => 3]);
        $this->travelTo(CarbonImmutable::parse('2026-09-30 10:00:00', 'UTC'));

        $this->get('/admin/activity-log?from=2026-09-01&to=2026-09-30&event=room_type.updated')->assertInertia(fn (Assert $page) => $page
            ->has('entries.data', 1)
            ->where('entries.data.0.changes', [
                ['field' => 'max_adults', 'label' => __('validation.attributes.max_adults'), 'old' => 2, 'new' => 3],
            ]));
    }

    public function test_other_hotels_entries_and_staff_are_invisible(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-10 08:00:00', 'UTC'));
        $hotelB = Hotel::factory()->create();
        $stranger = $this->staff(Role::Admin, ['name' => 'Stranger Admin'], $hotelB);
        $this->inHotel($hotelB, fn () => app(ActivityLogger::class)->log('auth.login', $stranger, actor: $stranger));
        $ours = $this->entryAt('2026-09-10 09:00:00', 'auth.login');
        $this->travelTo(CarbonImmutable::parse('2026-09-30 10:00:00', 'UTC'));

        $this->assertSame([$ours->id], $this->ids('from=2026-09-01&to=2026-09-30'));
        $this->assertSame([], $this->ids("from=2026-09-01&to=2026-09-30&user_id={$stranger->id}"));

        $this->get('/admin/activity-log')->assertInertia(fn (Assert $page) => $page
            ->where('userOptions', fn (Collection $options): bool => ! $options->pluck('label')->contains('Stranger Admin')));
    }
}
