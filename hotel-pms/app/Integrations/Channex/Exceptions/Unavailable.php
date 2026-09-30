<?php

namespace App\Integrations\Channex\Exceptions;

use Throwable;

/**
 * Channex could not be reached (DNS, TLS, timeout, no network).
 */
class Unavailable extends ChannexException
{
    public static function host(string $host, Throwable $previous): self
    {
        // The underlying message can include the full URL but never headers; keep only its class.
        return new self(sprintf('Channex (%s) could not be reached: %s.', $host, class_basename($previous)));
    }
}
