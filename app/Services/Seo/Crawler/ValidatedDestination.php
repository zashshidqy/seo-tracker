<?php

namespace App\Services\Seo\Crawler;

readonly class ValidatedDestination
{
    /**
     * @param  list<string>  $resolvedIps
     */
    public function __construct(
        public string $normalizedUrl,
        public string $scheme,
        public string $host,
        public int $port,
        public string $pinnedIp,
        public array $resolvedIps,
        public string $requestUrl = '',
    ) {}

    public function fetchUrl(): string
    {
        return $this->requestUrl !== '' ? $this->requestUrl : $this->normalizedUrl;
    }

    public function curlResolveEntry(): string
    {
        $formattedIp = str_contains($this->pinnedIp, ':')
            ? "[{$this->pinnedIp}]"
            : $this->pinnedIp;

        return "{$this->host}:{$this->port}:{$formattedIp}";
    }
}
