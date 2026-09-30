<?php

namespace Tests\Feature\Channex;

use App\Models\Hotel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Monolog\Handler\TestHandler;
use Tests\TestCase;

/**
 * `php artisan channex:ping`: a read-only connection check that never prints the API key.
 */
class ChannexPingCommandTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-channex-key-not-real';

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        config(['logging.channels.channex' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        Log::forgetChannel('channex');
    }

    /**
     * @return array{0: int, 1: string} exit code and output with whitespace collapsed
     */
    private function ping(array $options = []): array
    {
        $exitCode = Artisan::call('channex:ping', $options);
        $output = (string) preg_replace('/\s+/', ' ', Artisan::output());

        $this->assertStringNotContainsString(self::KEY, $output);
        $this->assertStringNotContainsString('channex-key', $output);

        return [$exitCode, $output];
    }

    public function test_a_working_key_lists_the_properties_it_can_see(): void
    {
        Http::fake(['staging.channex.io/api/v1/properties*' => Http::response($this->fixture('Channex/properties.list.json'))]);

        [$exitCode, $output] = $this->ping();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('staging.channex.io (staging)', $output);
        $this->assertStringContainsString(__('console.channex.configured'), $output);
        $this->assertStringContainsString(__('console.channex.authenticated', ['total' => 1]), $output);
        $this->assertStringContainsString('716305c4-561a-4561-a187-7f5b8aeb5920', $output);
        $this->assertStringContainsString('Demo Hotel', $output);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('user-api-key', self::KEY));
    }

    public function test_a_property_is_compared_with_the_hotel_and_nothing_is_written(): void
    {
        $hotel = Hotel::factory()->create(['currency' => 'TZS', 'timezone' => 'Africa/Dar_es_Salaam']);
        Http::fake([
            'staging.channex.io/api/v1/properties/716305c4-561a-4561-a187-7f5b8aeb5920' => Http::response($this->fixture('Channex/properties.show.json')),
            'staging.channex.io/api/v1/properties*' => Http::response($this->fixture('Channex/properties.list.json')),
        ]);

        [$exitCode, $output] = $this->ping(['--property' => '716305c4-561a-4561-a187-7f5b8aeb5920']);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString(__('console.channex.currency_mismatch', ['channex' => 'GBP', 'hotel' => 'TZS']), $output);
        $this->assertStringContainsString(__('console.channex.timezone_mismatch', ['channex' => 'Europe/London', 'hotel' => 'Africa/Dar_es_Salaam']), $output);

        Http::assertSentCount(2);
        Http::assertNotSent(fn (Request $request): bool => $request->method() !== 'GET');
        $this->assertNull($hotel->fresh()->channex_property_id);
    }

    public function test_a_missing_key_fails_before_calling_channex(): void
    {
        config(['services.channex.api_key' => '']);
        Http::fake();

        [$exitCode, $output] = $this->ping();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('CHANNEX_API_KEY', $output);
        Http::assertNothingSent();
    }

    public function test_a_rejected_key_fails(): void
    {
        Http::fake(['*' => Http::response($this->fixture('Channex/error.unauthorized.json'), 401)]);

        [$exitCode, $output] = $this->ping();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('Channex responded 401: unauthorized (Unauthorized)', $output);
    }

    public function test_server_and_connection_failures_fail(): void
    {
        Http::fake(['*' => Http::response(['errors' => ['code' => 'internal_error']], 500)]);
        $this->assertSame(1, $this->ping()[0]);

        Http::fake(['*' => Http::failedConnection()]);
        [$exitCode, $output] = $this->ping();
        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('could not be reached', $output);
    }

    public function test_a_non_staging_host_is_refused_outside_production(): void
    {
        config(['services.channex.api_url' => 'https://secure.channex.io/api/v1']);
        Http::fake();

        [$exitCode, $output] = $this->ping();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString(__('console.channex.not_staging'), $output);
        $this->assertStringContainsString('Refusing to call secure.channex.io', $output);
        Http::assertNothingSent();
    }
}
