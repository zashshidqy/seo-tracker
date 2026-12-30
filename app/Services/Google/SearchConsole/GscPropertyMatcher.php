<?php

namespace App\Services\Google\SearchConsole;

use App\Models\Website;

class GscPropertyMatcher
{
    /**
     * Safely classify and rank Search Console properties against a target Website.
     *
     * @param  list<array{siteUrl: string, permissionLevel: string}>  $properties
     * @return array{
     *     matching: list<array<string, mixed>>,
     *     other: list<array<string, mixed>>,
     *     recommended_url: ?string
     * }
     */
    public function matchForWebsite(Website $website, array $properties): array
    {
        $targetHost = strtolower(trim($website->domain));
        $targetApex = $this->stripWww($targetHost);
        $targetScheme = strtolower((string) (parse_url((string) $website->base_url, PHP_URL_SCHEME) ?: 'https'));
        $targetPath = $this->normalizePath((string) (parse_url((string) $website->base_url, PHP_URL_PATH) ?: '/'));

        $matching = [];
        $other = [];

        foreach ($properties as $prop) {
            $siteUrl = (string) ($prop['siteUrl'] ?? '');
            $permission = (string) ($prop['permissionLevel'] ?? 'siteRestrictedUser');
            if ($siteUrl === '') {
                continue;
            }

            $classified = $this->classifyProperty($siteUrl, $permission);
            $score = $this->scoreMatch($classified, $targetHost, $targetApex, $targetScheme, $targetPath);

            $enriched = [
                'siteUrl' => $siteUrl,
                'type' => $classified['type'],
                'type_label' => $classified['type'] === 'domain' ? 'Domain Property' : 'URL-Prefix Property',
                'permissionLevel' => $permission,
                'permission_label' => $this->permissionLabel($permission),
                'score' => $score['score'],
                'match_quality' => $score['quality'],
                'match_reason' => $score['reason'],
                'recommended' => false,
            ];

            if ($score['score'] > 0) {
                $matching[] = $enriched;
            } else {
                $other[] = $enriched;
            }
        }

        usort($matching, static function (array $a, array $b): int {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }

            return strcmp((string) $a['siteUrl'], (string) $b['siteUrl']);
        });

        usort($other, static fn (array $a, array $b): int => strcmp((string) $a['siteUrl'], (string) $b['siteUrl']));

        $recommendedUrl = null;
        if ($matching !== []) {
            $matching[0]['recommended'] = true;
            $recommendedUrl = (string) $matching[0]['siteUrl'];
        }

        return [
            'matching' => $matching,
            'other' => $other,
            'recommended_url' => $recommendedUrl,
        ];
    }

    public function permissionLabel(string $permissionLevel): string
    {
        return match ($permissionLevel) {
            'siteOwner' => 'Owner',
            'siteFullUser' => 'Full User',
            'siteRestrictedUser' => 'Restricted User',
            default => $permissionLevel,
        };
    }

    /**
     * @return array{type: string, host: string, apex: string, scheme: ?string, path: string}
     */
    private function classifyProperty(string $siteUrl, string $permission): array
    {
        if (str_starts_with(strtolower($siteUrl), 'sc-domain:')) {
            $domain = strtolower(trim(substr($siteUrl, strlen('sc-domain:'))));

            return [
                'type' => 'domain',
                'host' => $domain,
                'apex' => $this->stripWww($domain),
                'scheme' => null,
                'path' => '/',
            ];
        }

        $parts = parse_url($siteUrl);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $path = $this->normalizePath((string) ($parts['path'] ?? '/'));

        return [
            'type' => 'url_prefix',
            'host' => $host,
            'apex' => $this->stripWww($host),
            'scheme' => $scheme !== '' ? $scheme : null,
            'path' => $path,
        ];
    }

    /**
     * Strict domain/URL matching:
     * - Never matches unrelated lookalike domains (e.g. notexample.com vs example.com)
     * - Distinguishes apex, www/non-www, http/https, subdomains, and path prefixes
     *
     * @param  array{type: string, host: string, apex: string, scheme: ?string, path: string}  $prop
     * @return array{score: int, quality: string, reason: string}
     */
    private function scoreMatch(array $prop, string $targetHost, string $targetApex, string $targetScheme, string $targetPath): array
    {
        if ($prop['host'] === '' || $targetHost === '') {
            return ['score' => 0, 'quality' => 'none', 'reason' => 'Domain berbeda'];
        }

        if ($prop['type'] === 'domain') {
            // Exact domain property match (sc-domain:example.com for example.com or www.example.com)
            if ($prop['host'] === $targetApex) {
                return [
                    'score' => 95,
                    'quality' => 'domain_match',
                    'reason' => 'Domain Property mencakup seluruh varian HTTP/HTTPS & www',
                ];
            }

            // Domain property on parent apex covering a subdomain (e.g. sc-domain:example.com for blog.example.com)
            if (str_ends_with($targetHost, '.'.$prop['host'])) {
                return [
                    'score' => 70,
                    'quality' => 'subdomain_cover',
                    'reason' => 'Domain Property induk yang mencakup subdomain ini',
                ];
            }

            return ['score' => 0, 'quality' => 'none', 'reason' => 'Domain berbeda'];
        }

        // URL-prefix property
        $sameExactHost = $prop['host'] === $targetHost;
        $sameWwwVariant = $prop['apex'] === $targetApex
            && ($prop['host'] === 'www.'.$targetApex || $targetHost === 'www.'.$targetApex);

        if (! $sameExactHost && ! $sameWwwVariant) {
            return ['score' => 0, 'quality' => 'none', 'reason' => 'Domain / subdomain berbeda'];
        }

        $isRootProp = $prop['path'] === '/';
        $samePath = $prop['path'] === $targetPath;
        $propIsSubpath = ! $isRootProp && str_starts_with($prop['path'], $targetPath);
        $targetUnderPropPath = ! $isRootProp && str_starts_with($targetPath, $prop['path']);

        if (! $isRootProp && ! $samePath && ! $propIsSubpath && ! $targetUnderPropPath) {
            return ['score' => 0, 'quality' => 'none', 'reason' => 'Path properti tidak cocok'];
        }

        if ($sameExactHost && $prop['scheme'] === $targetScheme && $samePath) {
            return [
                'score' => 100,
                'quality' => 'exact',
                'reason' => 'Cocok persis dengan URL website',
            ];
        }

        if ($sameWwwVariant && $prop['scheme'] === $targetScheme && $isRootProp) {
            return [
                'score' => 88,
                'quality' => 'variant',
                'reason' => 'Cocok dengan varian www / non-www (HTTPS)',
            ];
        }

        if (($sameExactHost || $sameWwwVariant) && $isRootProp) {
            return [
                'score' => 78,
                'quality' => 'variant',
                'reason' => 'Cocok dengan varian protokol HTTP/HTTPS',
            ];
        }

        return [
            'score' => 62,
            'quality' => 'path_prefix',
            'reason' => 'Properti URL-Prefix khusus path '.$prop['path'],
        ];
    }

    private function stripWww(string $host): string
    {
        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    private function normalizePath(string $path): string
    {
        $trimmed = trim($path);
        if ($trimmed === '' || $trimmed === '/') {
            return '/';
        }

        return '/'.trim($trimmed, '/').'/';
    }
}
