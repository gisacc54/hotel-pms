<?php

namespace App\Integrations\Channex\Exceptions;

/**
 * The integration is not set up to make this call.
 */
class NotConfigured extends ChannexException
{
    public static function missingKey(): self
    {
        return new self('No Channex API key is configured (CHANNEX_API_KEY).');
    }

    public static function hostNotAllowed(string $host): self
    {
        return new self(sprintf('Refusing to call %s outside production: use the Channex staging API (staging.channex.io).', $host));
    }
}
