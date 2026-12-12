<?php

namespace App\Services\Serp;

use RuntimeException;
use Throwable;

class SerpProviderException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly string $safeMessage,
        public readonly bool $retryable = false,
        public readonly bool $rateLimited = false,
        ?Throwable $previous = null,
    ) {
        parent::__construct($safeMessage, 0, $previous);
    }
}
