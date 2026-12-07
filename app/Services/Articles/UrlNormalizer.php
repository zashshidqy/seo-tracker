<?php

namespace App\Services\Articles;

use InvalidArgumentException;

class UrlNormalizer
{
    /**
     * Conservatively normalize an HTTP(S) URL for deduplication without stripping query parameters.
     *
     * @throws InvalidArgumentException
     */
    public function normalize(string $rawUrl): string
    {
        return $this->normalizeInternal($rawUrl, stripTrailingSlash: true);
    }

    /**
     * Normalize an HTTP(S) URL for outbound HTTP requests while preserving trailing slashes
     * so servers like WordPress (canonical trailing-slash redirects) do not loop.
     *
     * @throws InvalidArgumentException
     */
    public function normalizeForRequest(string $rawUrl): string
    {
        return $this->normalizeInternal($rawUrl, stripTrailingSlash: false);
    }

    /**
     * @throws InvalidArgumentException
     */
    private function normalizeInternal(string $rawUrl, bool $stripTrailingSlash): string
    {
        $trimmed = trim($rawUrl);

        if ($trimmed === '') {
            throw new InvalidArgumentException('URL tidak boleh kosong.');
        }

        if (preg_match('/[\x00-\x1F\x7F\s]/', $trimmed) === 1) {
            throw new InvalidArgumentException('URL mengandung karakter kontrol atau spasi yang tidak valid.');
        }

        $parts = parse_url($trimmed);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new InvalidArgumentException('Format URL tidak valid. Sertakan skema http:// atau https://.');
        }

        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('Hanya skema URL HTTP atau HTTPS yang diizinkan.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('URL dengan kredensial userinfo tidak diizinkan.');
        }

        $host = strtolower(rtrim($parts['host'], '.'));
        if ($host === '' || ! $this->isSyntacticallyValidHost($host)) {
            throw new InvalidArgumentException('Host URL tidak valid.');
        }

        $port = $parts['port'] ?? null;
        $allowedPorts = array_map('intval', (array) config('seo.crawler.allowed_ports', [80, 443]));

        if ($port !== null && ! in_array((int) $port, $allowedPorts, true)) {
            throw new InvalidArgumentException("Port {$port} tidak diizinkan oleh kebijakan keamanan.");
        }

        $portSegment = '';
        if ($port !== null) {
            $isDefaultPort = ($scheme === 'http' && (int) $port === 80)
                || ($scheme === 'https' && (int) $port === 443);

            if (! $isDefaultPort) {
                $portSegment = ':'.$port;
            }
        }

        $path = $parts['path'] ?? '/';
        if ($path === '') {
            $path = '/';
        }

        $path = preg_replace('#/{2,}#', '/', $path) ?? $path;

        if ($stripTrailingSlash && $path !== '/') {
            $path = rtrim($path, '/');
        }

        $query = isset($parts['query']) && $parts['query'] !== ''
            ? '?'.$parts['query']
            : '';

        $normalized = "{$scheme}://{$host}{$portSegment}{$path}{$query}";

        if (strlen($normalized) > 2048) {
            throw new InvalidArgumentException('Panjang URL melebihi batas maksimal 2048 karakter.');
        }

        return $normalized;
    }

    public function extractHost(string $url): ?string
    {
        $parts = parse_url(trim($url));

        if ($parts === false || ! isset($parts['host'])) {
            return null;
        }

        return strtolower(rtrim($parts['host'], '.'));
    }

    private function isSyntacticallyValidHost(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return true;
        }

        return (bool) preg_match('/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.(?!-)[a-z0-9-]{1,63}(?<!-))*$/', $host);
    }
}
