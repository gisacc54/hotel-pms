<?php

namespace Tests\Feature\Bookings;

use App\Enums\Role;
use App\Models\Booking;
use App\Models\Hotel;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\Bookings\BookingService;
use App\Services\Inventory\AvailabilityService;
use App\Services\Inventory\InventoryBusy;
use App\Services\Inventory\NoAvailability;
use App\Services\Inventory\RoomBlockService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\MakesBookings;
use Tests\TestCase;
use Throwable;

/**
 * Launch criterion "no double booking in a test of simultaneous bookings for the last room"
 * (rule 8): separate processes, each with its own database connection, race for the last room on
 * committed data. Whoever locks the room type first holds it a moment, so the other has already
 * priced the stay and must be refused by the check inside the transaction. A held lock makes a
 * change give up after 5 seconds with "try again" instead of hanging.
 */
#[Group('concurrency')]
class LastRoomConcurrencyTest extends TestCase
{
    use DatabaseTruncation;
    use MakesBookings;

    private Hotel $hotel;

    private User $receptionist;

    private RoomType $type;

    private RatePlan $plan;

    protected function setUp(): void
    {
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('The concurrency tests need the pcntl extension.');
        }

        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00', 'UTC'));
        $this->receptionist = $this->staff(Role::Receptionist);
        $this->hotel = $this->receptionist->hotel;
        $this->type = RoomType::factory()->for($this->hotel)->create(['name' => 'Double']);
        Room::factory()->for($this->type)->create(['number' => '101']);
        $this->plan = $this->inHotel($this->hotel, fn () => RatePlan::factory()->for($this->type)->create(['base_price' => '150000.00']));
    }

    protected function tearDown(): void
    {
        // Committed data must not reach the next test, which may expect an empty database.
        $this->truncateTablesForAllConnections();

        parent::tearDown();
    }

    /**
     * Run each contender in its own process at the same moment.
     *
     * @param  list<callable(): mixed>  $contenders
     * @return list<array{outcome: string, message: string}> per contender: won, refused or failed
     */
    private function race(array $contenders): array
    {
        $directory = sys_get_temp_dir().'/pms-race-'.getmypid().'-'.bin2hex(random_bytes(4));
        mkdir($directory);
        $start = microtime(true) + 0.6;
        $pids = [];

        // No connection may be shared across processes: each opens its own.
        DB::disconnect();

        foreach ($contenders as $index => $contender) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'fork failed');

            if ($pid === 0) {
                $result = ['outcome' => 'failed', 'message' => ''];

                try {
                    DB::connection()->getPdo();
                    // Whoever locks the room types first keeps them a moment: the other contender
                    // has then priced the stay too, so the refusal must come from the locked check.
                    DB::listen(function (QueryExecuted $query): void {
                        if (str_contains($query->sql, 'from "room_types"') && str_contains($query->sql, 'for update')) {
                            usleep(300_000);
                        }
                    });

                    while (microtime(true) < $start) {
                        usleep(200);
                    }

                    $contender();
                    $result = ['outcome' => 'won', 'message' => ''];
                } catch (ValidationException|NoAvailability $e) {
                    $result = ['outcome' => 'refused', 'message' => $e->getMessage()];
                } catch (Throwable $e) {
                    $result = ['outcome' => 'failed', 'message' => $e::class.': '.$e->getMessage()];
                }

                file_put_contents("{$directory}/{$index}.json", json_encode($result));
                // End at once: the copy of PHPUnit and the app in this process must not shut down.
                posix_kill(getmypid(), SIGKILL);
            }

            $pids[] = $pid;
        }

        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $results = array_map(fn (int $index): array => json_decode((string) @file_get_contents("{$directory}/{$index}.json"), true) ?? ['outcome' => 'failed', 'message' => 'no result'], array_keys($contenders));
        array_map('unlink', glob("{$directory}/*") ?: []);
        rmdir($directory);

        return $results;
    }

    private function bookLastRoom(string $arrival = '2026-12-03', string $departure = '2026-12-05'): callable
    {
        return fn () => $this->inHotel($this->hotel, fn () => app(BookingService::class)->createDirect([
            'source' => 'phone',
            'guest' => ['first_name' => 'Racing', 'last_name' => 'Guest'],
            'rooms' => [$this->roomLine($this->plan, $arrival, $departure)],
        ], $this->receptionist));
    }

    private function available(string $night): int
    {
        return $this->inHotel($this->hotel, fn (): int => app(AvailabilityService::class)->forRange(CarbonImmutable::parse($night), CarbonImmutable::parse($night), [$this->type->id])[$this->type->id][$night]['available']);
    }

    /**
     * @param  list<array{outcome: string, message: string}>  $results
     */
    private function assertOneWinner(array $results): void
    {
        $this->assertSame([], array_values(array_filter($results, fn (array $result): bool => $result['outcome'] === 'failed')), 'no contender may crash');
        $outcomes = array_column($results, 'outcome');
        sort($outcomes);
        $this->assertSame(['refused', 'won'], $outcomes, json_encode($results));

        $loser = array_values(array_filter($results, fn (array $result): bool => $result['outcome'] === 'refused'))[0];
        $this->assertStringStartsWith('Not enough free rooms for this change', $loser['message'], 'refused by the check inside the locked transaction');
    }

    public function test_two_desks_booking_the_last_room_at_once_sell_it_once(): void
    {
        $results = $this->race([$this->bookLastRoom(), $this->bookLastRoom()]);

        $this->assertOneWinner($results);
        $this->assertSame(1, Booking::query()->withoutGlobalScopes()->count());
        $this->assertSame([0, 0], [$this->available('2026-12-03'), $this->available('2026-12-04')]);
        $this->assertSame(2, (int) DB::table('document_sequences')->value('next_value'), 'the refused booking gave its number back');
    }

    public function test_a_booking_and_a_room_block_for_the_last_room_cannot_both_win(): void
    {
        $block = fn () => $this->inHotel($this->hotel, fn () => app(RoomBlockService::class)->block(
            [Room::query()->withoutGlobalScopes()->value('id')],
            CarbonImmutable::parse('2026-12-04'),
            CarbonImmutable::parse('2026-12-04'),
            'Leak',
            null,
            $this->receptionist,
        ));

        $results = $this->race([$this->bookLastRoom(), $block]);

        $this->assertOneWinner($results);
        $this->assertSame(0, $this->available('2026-12-04'));
        $this->assertSame(1, Booking::query()->withoutGlobalScopes()->count() + DB::table('room_assignments')->where('kind', 'block')->whereNull('released_at')->count());
    }

    public function test_changing_a_booking_and_making_one_cannot_both_take_the_last_night(): void
    {
        $existing = $this->book($this->hotel, [$this->roomLine($this->plan, '2026-12-03', '2026-12-04')], [], $this->receptionist);
        $extend = fn () => $this->inHotel($this->hotel, fn () => app(BookingService::class)->modify(
            Booking::query()->findOrFail($existing->id),
            ['rooms' => [[...$this->roomLine($this->plan, '2026-12-03', '2026-12-05'), 'id' => $existing->rooms()->value('id')]]],
            $this->receptionist,
        ));

        $results = $this->race([$extend, $this->bookLastRoom('2026-12-04', '2026-12-05')]);

        $this->assertOneWinner($results);
        $this->assertSame(0, $this->available('2026-12-04'));
        $this->assertSame(1, (int) DB::table('booking_room_nights')->where('date', '2026-12-04')->count());
    }

    public function test_a_change_waits_at_most_five_seconds_for_a_lock_then_asks_to_try_again(): void
    {
        config(['database.connections.second' => config('database.connections.'.config('database.default'))]);
        $second = DB::connection('second');
        $second->beginTransaction();
        $second->select('SELECT id FROM room_types WHERE id = ? FOR UPDATE', [$this->type->id]);

        try {
            $started = microtime(true);
            $this->actingAs($this->receptionist)
                ->post('/admin/bookings', ['source' => 'phone', 'guest' => ['first_name' => 'Waiting', 'last_name' => 'Guest'], 'rooms' => [$this->roomLine($this->plan, '2026-12-03', '2026-12-04')]])
                ->assertSessionHas('error', __('inventory.busy'));
            $waited = microtime(true) - $started;

            $this->assertGreaterThanOrEqual(4.5, $waited);
            $this->assertLessThan(10, $waited, 'gives up after the 5-second lock wait, without retrying');
            $this->assertSame(0, Booking::query()->withoutGlobalScopes()->count());

            $this->expectException(InventoryBusy::class);
            ($this->bookLastRoom())();
        } finally {
            $second->rollBack();
            DB::purge('second');
        }
    }
}
