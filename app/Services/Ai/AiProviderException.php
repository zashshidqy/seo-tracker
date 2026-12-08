<?php

namespace App\Services\Ai;

use RuntimeException;

class AiProviderException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly bool $retryable = false,
    ) {
        parent::__construct($message, $httpStatus ?? 0);
    }

    public function isRateLimited(): bool
    {
        return $this->errorCode === 'RATE_LIMITED' || $this->httpStatus === 429;
    }
}
