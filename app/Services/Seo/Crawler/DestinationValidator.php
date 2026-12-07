<?php

namespace App\Services\Seo\Crawler;

use App\Services\Articles\DomainAllowlistService;
use App\Services\Articles\UrlNormalizer;
use InvalidArgumentException;

class DestinationValidator
{
    public function __construct(
        private readonly UrlNormalizer $normalizer,
        private readonly DomainAllowlistService $allowlistService,
        private readonly DnsResolverInterface $dnsResolver,
        private readonly IpSafetyClassifier $ipClassifier,
    ) {}

    /**
     * Validate URL syntax, scheme, port, allowlist host, DNS resolution, and public IP safety.
     *
     * @throws CrawlerSecurityException
     */
    public function validate(string $rawUrl): ValidatedDestination
    {
        try {
            $normalizedUrl = $this->normalizer->normalize($rawUrl);
            $requestUrl = $this->normalizer->normalizeForRequest($rawUrl);
        } catch (InvalidArgumentException $exception) {
            throw new CrawlerSecurityException('INVALID_URL', $exception->getMessage());
        }

        $parts = parse_url($normalizedUrl);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);

        if (! $this->allowlistService->isHostAllowed($host)) {
            throw new CrawlerSecurityException(
                'HOST_NOT_ALLOWED',
                "Host {$host} tidak termasuk dalam domain allowlist yang diizinkan."
            );
        }

        $resolvedIps = $this->dnsResolver->resolveAll($host);

        if ($resolvedIps === []) {
            throw new CrawlerSecurityException(
                'DNS_RESOLUTION_FAILED',
                "Gagal melakukan resolusi DNS untuk host {$host}."
            );
        }

        foreach ($resolvedIps as $ip) {
            if (! $this->ipClassifier->isPublicIp($ip)) {
                throw new CrawlerSecurityException(
                    'SSRF_BLOCKED_IP',
                    "Tujuan {$host} mengarah ke alamat IP non-publik yang diblokir kebijakan keamanan."
                );
            }
        }

        return new ValidatedDestination(
            normalizedUrl: $normalizedUrl,
            scheme: $scheme,
            host: $host,
            port: $port,
            pinnedIp: $resolvedIps[0],
            resolvedIps: $resolvedIps,
            requestUrl: $requestUrl,
        );
    }
}
