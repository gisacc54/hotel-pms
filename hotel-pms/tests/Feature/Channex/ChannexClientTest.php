<?php

namespace Tests\Feature\Channex;

use App\Integrations\Channex\Client\ChannexClient;
use App\Integrations\Channex\Exceptions\ChannexException;
use App\Integrations\Channex\Exceptions\NotConfigured;
use App\Integrations\Channex\Exceptions\NotFound;
use App\Integrations\Channex\Exceptions\RateLimited;
use App\Integrations\Channex\Exceptions\ServerError;
use App\Integrations\Channex\Exceptions\Unauthorized;
use App\Integrations\Channex\Exceptions\Unavailable;
use App\Integrations\Channex\Exceptions\ValidationFailed;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Logger;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The Channex API client (IR-1.1 prep, NFR-6): key in the `user-api-key` header, staging only
 * outside production, typed errors without secrets or response bodies, every call logged.
 */
class ChannexClientTest extends TestCase
{
    private const KEY = 'test-channex-key-not-real';

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        config(['logging.channels.channex' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        Log::forgetChannel('channex');
    }

    private function channexLog(): TestHandler
    {
        /** @var Logger $logger */
        $logger = Log::channel('channex');

        return $logger->getLogger()->getHandlers()[0];
    }

    public function test_it_sends_the_key_in_the_user_api_key_header_to_staging(): void
    {
        Http::fake(['staging.channex.io/api/v1/properties*' => Http::response($this->fixture('Channex/properties.list.json'))]);

        $result = app(ChannexClient::class)->listProperties(page: 2, limit: 500);

        $this->assertSame('Demo Hotel', $result['data'][0]['attributes']['title']);
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return $request->method() === 'GET'
                && str_starts_with($request->url(), 'https://staging.channex.io/api/v1/properties?')
                && $request->hasHeader('user-api-key', self::KEY)
                && $query === ['pagination' => ['page' => '2', 'limit' => '100']];
        });
    }

    public function test_every_call_is_logged_without_the_key(): void
    {
        Http::fake(['*' => Http::response($this->fixture('Channex/properties.show.json'))]);

        app(ChannexClient::class)->getProperty('716305c4-561a-4561-a187-7f5b8aeb5920');

        $records = $this->channexLog()->getRecords();
        $this->assertCount(1, $records);
        $this->assertSame('GET /properties/716305c4-561a-4561-a187-7f5b8aeb5920', $records[0]->message);
        $this->assertSame('staging.channex.io', $records[0]->context['host']);
        $this->assertSame(200, $records[0]->context['status']);
        $this->assertIsInt($records[0]->context['duration_ms']);
        $this->assertStringNotContainsString(self::KEY, (string) json_encode($records[0]->toArray()));
        $this->assertStringNotContainsString('Demo Hotel', (string) json_encode($records[0]->toArray()), 'response bodies are not logged');
    }

    /**
     * @return iterable<string, array{int, class-string<ChannexException>, int}>
     */
    public static function failures(): iterable
    {
        yield '401' => [401, Unauthorized::class, 1];
        yield '403' => [403, Unauthorized::class, 1];
        yield '404' => [404, NotFound::class, 1];
        yield '422' => [422, ValidationFailed::class, 1];
        yield '429' => [429, RateLimited::class, 1];
        yield '500 (retried once)' => [500, ServerError::class, 2];
        yield '503 (retried once)' => [503, ServerError::class, 2];
        yield '418' => [418, ChannexException::class, 1];
    }

    /**
     * @param  class-string<ChannexException>  $exception
     */
    #[DataProvider('failures')]
    public function test_errors_become_typed_exceptions_without_secrets_or_bodies(int $status, string $exception, int $attempts): void
    {
        Http::fake(['*' => Http::response([
            'errors' => ['code' => 'some_code', 'title' => 'Some title', 'details' => ['guest' => ['Card 4111111111111111 of Jane Guest']]],
        ], $status)]);

        try {
            app(ChannexClient::class)->listProperties();
            $this->fail('No exception was thrown.');
        } catch (ChannexException $e) {
            $this->assertSame($exception, $e::class);
            $this->assertSame($status, $e->status);
            $this->assertSame('some_code', $e->errorCode);
            $this->assertSame("Channex responded {$status}: some_code (Some title)", $e->getMessage());
        }

        Http::assertSentCount($attempts);
    }

    public function test_the_recorded_unauthorized_response_is_understood(): void
    {
        Http::fake(['*' => Http::response($this->fixture('Channex/error.unauthorized.json'), 401)]);

        $this->expectException(Unauthorized::class);
        $this->expectExceptionMessage('Channex responded 401: unauthorized (Unauthorized)');

        app(ChannexClient::class)->listProperties();
    }

    public function test_a_connection_failure_is_retried_then_reported_as_unavailable(): void
    {
        Http::fake(['*' => Http::failedConnection('cURL error 6: Could not resolve host: staging.channex.io')]);

        try {
            app(ChannexClient::class)->listProperties();
            $this->fail('No exception was thrown.');
        } catch (Unavailable $e) {
            $this->assertStringContainsString('staging.channex.io', $e->getMessage());
            $this->assertNull($e->status);
        }

        $this->assertCount(1, $this->channexLog()->getRecords());
        $this->assertNull($this->channexLog()->getRecords()[0]->context['status']);
    }

    public function test_nothing_is_sent_without_a_key(): void
    {
        Http::fake();

        foreach ([null, '', '   '] as $key) {
            config(['services.channex.api_key' => $key]);

            try {
                app(ChannexClient::class)->listProperties();
                $this->fail('No exception was thrown.');
            } catch (NotConfigured $e) {
                $this->assertStringContainsString('CHANNEX_API_KEY', $e->getMessage());
            }
        }

        Http::assertNothingSent();
    }

    public function test_only_staging_may_be_called_outside_production(): void
    {
        Http::fake(['*' => Http::response($this->fixture('Channex/properties.list.json'))]);
        config(['services.channex.api_url' => 'https://secure.channex.io/api/v1']);

        try {
            app(ChannexClient::class)->listProperties();
            $this->fail('A non-staging host was called outside production.');
        } catch (NotConfigured $e) {
            $this->assertStringContainsString('secure.channex.io', $e->getMessage());
        }

        Http::assertNothingSent();

        $production = ChannexClient::fromConfig(['api_url' => 'https://secure.channex.io/api/v1', 'api_key' => self::KEY], production: true);
        $production->listProperties();

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://secure.channex.io/api/v1/properties'));
    }

    public function test_property_ids_cannot_change_the_path(): void
    {
        Http::fake(['*' => Http::response([], 404)]);

        try {
            app(ChannexClient::class)->getProperty('../bookings');
        } catch (NotFound) {
            // expected
        }

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://staging.channex.io/api/v1/properties/..%2Fbookings');
    }
}
