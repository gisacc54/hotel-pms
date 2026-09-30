<?php

namespace App\Integrations\Channex\Client;

use App\Integrations\Channex\Exceptions\ChannexException;
use App\Integrations\Channex\Exceptions\NotConfigured;
use App\Integrations\Channex\Exceptions\Unavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * HTTP client for the Channex API (JSON:API style). The key travels in the `user-api-key` header
 * and never appears in exceptions or logs; every call is logged to the `channex` channel with
 * method, path, status and duration only (IR-4.1 gets its own sync log table in M5).
 *
 * Outside production only the staging host may be called (CLAUDE.md: staging for development and
 * tests). Idempotent GETs are retried on connection errors and 5xx; writes (M5) are retried by
 * their queue jobs, never here.
 */
final class ChannexClient
{
    public const STAGING_HOST = 'staging.channex.io';

    public function __construct(
        private readonly string $baseUrl,
        #[\SensitiveParameter] private readonly ?string $apiKey,
        private readonly bool $production,
        private readonly int $timeout = 15,
        private readonly int $connectTimeout = 5,
    ) {}

    /**
     * @param  array{api_url?: string|null, api_key?: string|null, timeout?: int|null, connect_timeout?: int|null}  $config
     */
    public static function fromConfig(array $config, bool $production): self
    {
        return new self(
            rtrim((string) ($config['api_url'] ?? 'https://'.self::STAGING_HOST.'/api/v1'), '/'),
            $config['api_key'] ?? null,
            $production,
            (int) ($config['timeout'] ?? 15),
            (int) ($config['connect_timeout'] ?? 5),
        );
    }

    public function host(): string
    {
        return (string) parse_url($this->baseUrl, PHP_URL_HOST);
    }

    public function isStaging(): bool
    {
        return $this->host() === self::STAGING_HOST;
    }

    /**
     * GET /properties — the properties this API key can see.
     *
     * @return array{data?: list<array<string, mixed>>, meta?: array<string, mixed>}
     */
    public function listProperties(int $page = 1, int $limit = 10): array
    {
        return $this->get('properties', ['pagination' => ['page' => $page, 'limit' => min($limit, 100)]]);
    }

    /**
     * GET /properties/{id}
     *
     * @return array{data?: array<string, mixed>}
     */
    public function getProperty(string $propertyId): array
    {
        return $this->get('properties/'.rawurlencode($propertyId));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     *
     * @throws ChannexException
     */
    private function get(string $path, array $query = []): array
    {
        $this->assertCallable();
        $started = hrtime(true);

        try {
            $response = $this->request()
                ->retry(2, 300, fn (\Throwable $e): bool => $e instanceof ConnectionException
                    || ($e instanceof RequestException && $e->response->serverError()), throw: false)
                ->get($path, $query);
        } catch (ConnectionException $e) {
            $this->logCall('GET', $path, null, $started);

            throw Unavailable::host($this->host(), $e);
        }

        $this->logCall('GET', $path, $response->status(), $started);

        return $this->decode($response);
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        if (! $response->successful()) {
            throw ChannexException::fromResponse($response);
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withHeaders(['user-api-key' => (string) $this->apiKey])
            ->acceptJson()
            ->asJson()
            ->withUserAgent('HotelPMS/1')
            ->timeout($this->timeout)
            ->connectTimeout($this->connectTimeout);
    }

    private function assertCallable(): void
    {
        if ($this->apiKey === null || trim($this->apiKey) === '') {
            throw NotConfigured::missingKey();
        }

        if (! $this->production && ! $this->isStaging()) {
            throw NotConfigured::hostNotAllowed($this->host());
        }
    }

    private function logCall(string $method, string $path, ?int $status, int|float $started): void
    {
        Log::channel('channex')->info("{$method} /{$path}", [
            'host' => $this->host(),
            'status' => $status,
            'duration_ms' => (int) round((hrtime(true) - $started) / 1_000_000),
        ]);
    }
}
