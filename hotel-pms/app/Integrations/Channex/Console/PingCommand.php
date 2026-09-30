<?php

namespace App\Integrations\Channex\Console;

use App\Integrations\Channex\Client\ChannexClient;
use App\Integrations\Channex\Exceptions\ChannexException;
use App\Models\Hotel;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Diagnostic only: checks that the configured Channex key works (read-only calls) and shows what
 * it can see. It never prints any part of the key and never changes anything in Channex. (Channex
 * certification requires every sync to come from real PMS actions, never from scripts.)
 */
#[AsCommand(name: 'channex:ping', description: 'Check the Channex API connection (read-only; never prints the API key)')]
class PingCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'channex:ping {--property= : A Channex property UUID to check as well}';

    public function handle(): int
    {
        /** @var array{api_url?: string, api_key?: string|null, webhook_secret?: string|null, property_id?: string|null} $config */
        $config = (array) config('services.channex', []);
        $host = (string) parse_url((string) ($config['api_url'] ?? ''), PHP_URL_HOST);
        $isStaging = $host === ChannexClient::STAGING_HOST;

        $this->components->twoColumnDetail(__('console.channex.host'), $host.($isStaging ? ' ('.__('console.channex.staging').')' : ''));

        if (blank($config['api_key'] ?? null)) {
            $this->components->error(__('console.channex.key_missing'));

            return self::FAILURE;
        }

        $this->components->twoColumnDetail(__('console.channex.api_key'), __('console.channex.configured'));
        $this->components->twoColumnDetail(
            __('console.channex.webhook_secret'),
            blank($config['webhook_secret'] ?? null) ? __('console.channex.not_set') : __('console.channex.configured'),
        );

        if (! $isStaging) {
            $this->components->warn(__('console.channex.not_staging'));
        }

        try {
            $client = app(ChannexClient::class);
            $properties = $client->listProperties();
            $data = $properties['data'] ?? [];

            $this->components->info(__('console.channex.authenticated', ['total' => $properties['meta']['total'] ?? count($data)]));

            if ($data !== []) {
                $this->table(
                    [__('console.channex.id'), __('console.channex.title'), __('console.channex.currency'), __('console.channex.timezone')],
                    array_map(fn (array $property): array => [
                        $property['id'] ?? '',
                        $property['attributes']['title'] ?? '',
                        $property['attributes']['currency'] ?? '',
                        $property['attributes']['timezone'] ?? '',
                    ], array_slice($data, 0, 10)),
                );
            }

            $hotel = Hotel::query()->oldest('id')->first();
            $propertyId = $this->option('property') ?: ($hotel?->channex_property_id ?: ($config['property_id'] ?? null));

            if (filled($propertyId)) {
                $this->checkProperty($client, (string) $propertyId, $hotel);
            }
        } catch (ChannexException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function checkProperty(ChannexClient $client, string $propertyId, ?Hotel $hotel): void
    {
        $attributes = $client->getProperty($propertyId)['data']['attributes'] ?? [];

        $this->components->twoColumnDetail(__('console.channex.property'), ($attributes['title'] ?? '?').' ['.$propertyId.']');
        $this->components->twoColumnDetail(__('console.channex.currency'), (string) ($attributes['currency'] ?? '—'));
        $this->components->twoColumnDetail(__('console.channex.timezone'), (string) ($attributes['timezone'] ?? '—'));

        if ($hotel !== null && isset($attributes['currency']) && $attributes['currency'] !== $hotel->currency) {
            $this->components->warn(__('console.channex.currency_mismatch', ['channex' => $attributes['currency'], 'hotel' => $hotel->currency]));
        }

        if ($hotel !== null && isset($attributes['timezone']) && $attributes['timezone'] !== $hotel->timezone) {
            $this->components->warn(__('console.channex.timezone_mismatch', ['channex' => $attributes['timezone'], 'hotel' => $hotel->timezone]));
        }
    }
}
