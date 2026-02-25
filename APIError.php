<?php

declare(strict_types=1);

namespace Rapttor\WhopSdk\Exceptions;

/**
 * Base class for all Whop SDK exceptions.
 */
class APIError extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $statusCode = null,
        public readonly ?string $body = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode ?? 0, $previous);
    }
}
