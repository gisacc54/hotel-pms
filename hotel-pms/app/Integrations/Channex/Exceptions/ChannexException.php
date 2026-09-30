<?php

namespace App\Integrations\Channex\Exceptions;

use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * Base for every Channex API failure. Messages carry the HTTP status and Channex's error code and
 * title only — never request headers (the API key) or response bodies (which may hold guest or
 * card data).
 */
class ChannexException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null, public readonly ?string $errorCode = null)
    {
        parent::__construct($message);
    }

    public static function fromResponse(Response $response): self
    {
        $status = $response->status();
        $code = self::stringOrNull($response->json('errors.code'));
        $title = self::stringOrNull($response->json('errors.title'));
        $message = trim(sprintf('Channex responded %d%s', $status, $code || $title ? ': '.trim(($code ?? '').' '.($title ? "({$title})" : '')) : '.'));

        return match (true) {
            $status === 401, $status === 403 => new Unauthorized($message, $status, $code),
            $status === 404 => new NotFound($message, $status, $code),
            $status === 422 => new ValidationFailed($message, $status, $code),
            $status === 429 => new RateLimited($message, $status, $code),
            $status >= 500 => new ServerError($message, $status, $code),
            default => new self($message, $status, $code),
        };
    }

    private static function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? mb_substr($value, 0, 120) : null;
    }
}
