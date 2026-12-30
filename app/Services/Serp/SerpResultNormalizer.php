<?php

namespace App\Services\Serp;

/**
 * Converts raw provider rows into the single internal SERP result schema.
 */
class SerpResultNormalizer
{
    /**
     * @param  list<array{position: mixed, url: mixed, title?: mixed, snippet?: mixed, type?: string}>  $rows
     * @return list<array{position: int, url: string, domain: string, title: string, snippet: ?string, result_type: string}>
     */
    public function normalize(array $rows, int $limit): array
    {
        $out = [];
        $fallback = 1;

        foreach ($rows as $row) {
            $url = trim((string) ($row['url'] ?? ''));
            if ($url === '' || ! preg_match('#^https?://#i', $url)) {
                continue;
            }

            $pos = isset($row['position']) && is_numeric($row['position']) ? (int) $row['position'] : $fallback;
            $pos = max(1, $pos);
            $fallback = $pos + 1;

            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            $host = preg_replace('/^www\./', '', $host) ?? $host;

            $out[] = [
                'position' => $pos,
                'url' => $url,
                'domain' => $host,
                'title' => trim((string) ($row['title'] ?? '')),
                'snippet' => isset($row['snippet']) && $row['snippet'] !== '' ? trim((string) $row['snippet']) : null,
                'result_type' => (string) ($row['type'] ?? 'organic'),
            ];
        }

        usort($out, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);

        return array_slice($out, 0, max(1, $limit));
    }

    /**
     * Map an HTTP status to a normalized error code (shared by all HTTP adapters).
     */
    public function errorCodeForHttpStatus(int $status): string
    {
        return match (true) {
            in_array($status, [401, 403], true) => 'invalid_credentials',
            $status === 402 => 'insufficient_quota',
            $status === 429 => 'rate_limited',
            in_array($status, [400, 404, 422], true) => 'configuration_error',
            default => 'provider_unavailable',
        };
    }
}
