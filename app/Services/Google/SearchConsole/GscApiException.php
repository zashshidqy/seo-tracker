<?php

namespace App\Services\Google\SearchConsole;

use RuntimeException;

class GscApiException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $httpStatus = 500,
        public readonly bool $retryable = false,
    ) {
        parent::__construct($message);
    }
}
