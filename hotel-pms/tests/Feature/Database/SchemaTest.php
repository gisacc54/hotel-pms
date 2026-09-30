<?php

namespace Tests\Feature\Database;

use App\Models\ActivityLog;
use App\Models\Hotel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Database-level guarantees: rule 2 (hotel_id everywhere), rule 4 (UTC timestamps), the extensions
 * rule 8 needs, CHECK constraints and the append-only activity log (rule 6).
 */
class SchemaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Framework tables and the tenant root itself (documented next to rule 2 in CLAUDE.md).
     *
     * @var list<string>
     */
    private const EXEMPT = [
        'hotels', 'migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs',
        'sessions', 'password_reset_tokens', 'staff_invitation_tokens',
    ];

    public function test_the_required_extensions_are_installed(): void
    {
        $extensions = DB::table('pg_extension')->pluck('extname')->all();

        $this->assertContains('btree_gist', $extensions);
        $this->assertContains('citext', $extensions);
    }

    public function test_every_domain_table_has_a_not_null_hotel_id_foreign_key(): void
    {
        $tables = DB::table('information_schema.tables')
            ->where('table_schema', 'public')
            ->where('table_type', 'BASE TABLE')
            ->pluck('table_name')
            ->reject(fn (string $table): bool => in_array($table, self::EXEMPT, true))
            ->values();

        $this->assertNotEmpty($tables);

        foreach ($tables as $table) {
            $column = DB::table('information_schema.columns')
                ->where('table_schema', 'public')->where('table_name', $table)->where('column_name', 'hotel_id')
                ->first();

            $this->assertNotNull($column, "Table {$table} has no hotel_id column.");
            $this->assertSame('NO', $column->is_nullable, "{$table}.hotel_id must be NOT NULL.");

            $foreignKey = DB::selectOne(<<<'SQL'
                SELECT 1 FROM information_schema.table_constraints tc
                JOIN information_schema.key_column_usage kcu ON kcu.constraint_name = tc.constraint_name
                JOIN information_schema.constraint_column_usage ccu ON ccu.constraint_name = tc.constraint_name
                WHERE tc.constraint_type = 'FOREIGN KEY' AND tc.table_name = ? AND kcu.column_name = 'hotel_id'
                  AND ccu.table_name = 'hotels'
                SQL, [$table]);

            $this->assertNotNull($foreignKey, "{$table}.hotel_id must reference hotels.");
        }
    }

    public function test_app_tables_use_timestamps_with_time_zone(): void
    {
        $naive = DB::table('information_schema.columns')
            ->where('table_schema', 'public')
            ->where('data_type', 'timestamp without time zone')
            ->whereNotIn('table_name', ['failed_jobs', 'jobs', 'job_batches', 'cache', 'cache_locks', 'sessions', 'migrations'])
            ->get(['table_name', 'column_name'])
            ->map(fn ($column): string => "{$column->table_name}.{$column->column_name}")
            ->all();

        $this->assertSame([], $naive);
    }

    public function test_the_connection_runs_in_utc_and_stores_the_correct_instant(): void
    {
        $this->assertSame('UTC', DB::selectOne('SHOW TIME ZONE')->TimeZone);

        $user = User::factory()->create();
        $local = CarbonImmutable::parse('2026-09-30 13:00:00', 'Africa/Dar_es_Salaam');
        $user->forceFill(['last_login_at' => $local])->saveQuietly();

        $stored = DB::selectOne("SELECT to_char(last_login_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS') AS utc FROM users WHERE id = ?", [$user->id]);

        $this->assertSame('2026-09-30 10:00:00', $stored->utc);
        $this->assertTrue($user->fresh()->last_login_at->equalTo($local));
    }

    public function test_check_constraints_reject_bad_rows(): void
    {
        $hotel = Hotel::factory()->create();

        $this->assertRejected(fn () => DB::table('hotels')->where('id', $hotel->id)->update(['currency' => 'usd']));
        $this->assertRejected(fn () => DB::table('hotels')->where('id', $hotel->id)->update(['session_timeout_minutes' => 2]));
        $this->assertRejected(fn () => DB::table('users')->insert([
            'hotel_id' => $hotel->id, 'name' => 'X', 'email' => 'x@example.com', 'password' => 'x',
            'roles' => json_encode(['superuser']),
        ]));
        $this->assertRejected(fn () => DB::table('users')->insert([
            'hotel_id' => $hotel->id, 'name' => 'X', 'email' => 'y@example.com', 'password' => 'x',
            'roles' => json_encode([]),
        ]));
        $this->assertRejected(fn () => DB::table('room_types')->insert([
            'hotel_id' => $hotel->id, 'name' => 'Double', 'code' => 'dbl', 'max_adults' => 2,
        ]));
        $this->assertRejected(fn () => DB::table('room_types')->insert([
            'hotel_id' => $hotel->id, 'name' => 'Double', 'code' => 'DBL', 'max_adults' => 0,
        ]));
    }

    public function test_emails_are_unique_case_insensitively(): void
    {
        User::factory()->create(['email' => 'Asha@Example.com']);

        $this->assertRejected(fn () => User::factory()->create(['email' => 'asha@example.com']));
    }

    public function test_the_activity_log_is_append_only_in_the_database(): void
    {
        $hotel = Hotel::factory()->create();
        $entry = ActivityLog::query()->withoutGlobalScopes()->where('hotel_id', $hotel->id)->firstOrFail();

        $this->assertRejected(fn () => DB::table('activity_logs')->where('id', $entry->id)->update(['event' => 'tampered']));
        $this->assertRejected(fn () => DB::table('activity_logs')->where('id', $entry->id)->delete());

        $this->assertSame('hotel.created', DB::table('activity_logs')->where('id', $entry->id)->value('event'));
    }

    /**
     * A failed statement aborts the surrounding Postgres transaction, so expected failures run
     * inside a nested transaction (a savepoint) that is rolled back on its own.
     */
    private function assertRejected(callable $statement): void
    {
        try {
            DB::transaction(fn () => $statement());
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('The database accepted a row it should have rejected.');
    }
}
