<?php

namespace App\Integrations\Channex;

use App\Integrations\Channex\Client\ChannexClient;
use App\Integrations\Channex\Console\PingCommand;
use Illuminate\Support\ServiceProvider;

/**
 * The Channex integration module (CLAUDE.md: one module, replaceable and testable in isolation).
 * M1: the API client and the `channex:ping` diagnostic. M5 adds the sync outbox, jobs on the
 * `channex` queue, the webhook route and the schedule here.
 */
class ChannexServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Transient: built from config each time, so tests can change config per case.
        $this->app->bind(ChannexClient::class, fn ($app): ChannexClient => ChannexClient::fromConfig(
            (array) $app['config']->get('services.channex', []),
            $app->isProduction(),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([PingCommand::class]);
        }
    }
}
