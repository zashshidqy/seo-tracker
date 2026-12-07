<?php

namespace App\Services\Seo\Crawler;

use RuntimeException;

class CrawlerSecurityException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }
}
