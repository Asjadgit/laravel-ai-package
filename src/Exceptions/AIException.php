<?php

namespace Asjad\LaravelAI\Exceptions;

use RuntimeException;
use Throwable;

class AIException extends RuntimeException
{
    /**
     * @param int|null $status HTTP status returned by the provider, or null if there was no error response.
     */
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $status ?? 0, $previous);
    }
}
