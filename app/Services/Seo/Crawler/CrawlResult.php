<?php

namespace App\Services\Seo\Crawler;

readonly class CrawlResult
{
    /**
     * @param  list<string>  $redirectChain
     * @param  list<string>  $xRobotsTags
     */
    public function __construct(
        public bool $successful,
        public bool $blocked = false,
        public ?int $httpStatus = null,
        public ?string $finalUrl = null,
        public ?string $contentType = null,
        public ?string $body = null,
        public array $redirectChain = [],
        public array $xRobotsTags = [],
        public ?string $pinnedIp = null,
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
    ) {}

    /**
     * @param  list<string>  $redirectChain
     */
    public static function failed(
        string $errorCode,
        string $errorMessage,
        ?int $httpStatus = null,
        ?string $finalUrl = null,
        ?string $contentType = null,
        array $redirectChain = [],
    ): self {
        return new self(
            successful: false,
            blocked: false,
            httpStatus: $httpStatus,
            finalUrl: $finalUrl,
            contentType: $contentType,
            body: null,
            redirectChain: $redirectChain,
            errorCode: $errorCode,
            errorMessage: $errorMessage,
        );
    }

    public static function blocked(string $errorCode, string $errorMessage, ?string $finalUrl = null): self
    {
        return new self(
            successful: false,
            blocked: true,
            finalUrl: $finalUrl,
            errorCode: $errorCode,
            errorMessage: $errorMessage,
        );
    }
}
