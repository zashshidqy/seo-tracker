<?php

namespace App\Services\Serp;

use App\Models\Website;

class SerpDomainClassifier
{
    /**
     * Accurately determine if a SERP result URL belongs to the target Website
     * considering verified domain, www/non-www, valid subdomains (when domain property),
     * and exact host boundaries (NEVER matching lookalikes like notexample.com!).
     *
     * @param  list<string>  $trackedCompetitorDomains
     * @param  list<string>  $ignoredDomains
     * @return array{domain: string, category: string, page_type: string, is_tracked: bool, is_ignored: bool}
     */
    public function classify(
        Website $website,
        string $resultUrl,
        array $trackedCompetitorDomains = [],
        array $ignoredDomains = [],
    ): array {
        $resultHost = strtolower((string) parse_url(trim($resultUrl), PHP_URL_HOST));
        $resultApex = $this->stripWww($resultHost);

        $siteHost = strtolower(trim($website->domain));
        $siteApex = $this->stripWww($siteHost);

        $isOwn = false;
        if ($resultHost !== '' && $siteHost !== '') {
            if ($resultHost === $siteHost || $resultApex === $siteApex) {
                $isOwn = true;
            } elseif ($website->isDomainProperty() && str_ends_with($resultHost, '.'.$siteApex)) {
                $isOwn = true;
            } elseif (str_ends_with($resultHost, '.'.$siteHost)) {
                $isOwn = true;
            }
        }

        $isIgnored = in_array($resultApex, $ignoredDomains, true) || in_array($resultHost, $ignoredDomains, true);
        $isTracked = ! $isOwn && (in_array($resultApex, $trackedCompetitorDomains, true) || in_array($resultHost, $trackedCompetitorDomains, true));

        $category = $isOwn
            ? 'own_website'
            : ($isIgnored ? 'other' : 'competitor');

        return [
            'domain' => $resultHost !== '' ? $resultHost : 'unknown',
            'category' => $category,
            'page_type' => $this->detectPageType($resultUrl),
            'is_tracked' => $isTracked,
            'is_ignored' => $isIgnored,
        ];
    }

    public function detectPageType(string $url): string
    {
        $path = strtolower(trim((string) parse_url($url, PHP_URL_PATH), '/'));
        if ($path === '') {
            return 'homepage';
        }

        if (preg_match('#^(blog|artikel|article|news|berita|panduan|tips|tutorial|post|posts)/#', $path) === 1) {
            return 'article';
        }

        if (preg_match('#^(jasa|layanan|service|services|produk|product|products|solusi|solution|harga|pricing)#', $path) === 1) {
            return 'service';
        }

        if (substr_count($path, '/') === 0 && strlen($path) > 20) {
            return 'article';
        }

        return 'page';
    }

    private function stripWww(string $host): string
    {
        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }
}
