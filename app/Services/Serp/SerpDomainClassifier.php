<?php

namespace App\Services\Serp;

use App\Models\Website;

class SerpDomainClassifier
{
    /** @var list<string> */
    private const MARKETPLACE_DOMAINS = [
        'tokopedia.com', 'shopee.co.id', 'shopee.com', 'lazada.co.id', 'lazada.com',
        'blibli.com', 'bukalapak.com', 'zalora.co.id', 'olx.co.id', 'amazon.com',
        'amazon.co.uk', 'ebay.com', 'aliexpress.com', 'bhinneka.com', 'ralali.com',
    ];

    /** @var list<string> */
    private const DIRECTORY_DOMAINS = [
        'yelp.com', 'yellowpages.com', 'tripadvisor.com', 'tripadvisor.co.id', 'clutch.co',
        'g2.com', 'capterra.com', 'trustpilot.com', 'crunchbase.com', 'glassdoor.com',
        'jobstreet.co.id', 'glints.com', 'indonetwork.co.id', 'indotrading.com', 'katalog.inaproc.id',
    ];

    /** @var list<string> */
    private const SOCIAL_DOMAINS = [
        'instagram.com', 'facebook.com', 'youtube.com', 'youtu.be', 'tiktok.com',
        'linkedin.com', 'x.com', 'twitter.com', 'pinterest.com', 'reddit.com',
        'quora.com', 'threads.net', 'medium.com',
    ];

    /** @var list<string> */
    private const NEWS_DOMAINS = [
        'kompas.com', 'detik.com', 'tribunnews.com', 'cnnindonesia.com', 'liputan6.com',
        'tempo.co', 'cnbcindonesia.com', 'bisnis.com', 'kontan.co.id', 'kumparan.com',
        'idntimes.com', 'suara.com', 'merdeka.com', 'antaranews.com', 'republika.co.id',
        'okezone.com', 'sindonews.com', 'viva.co.id', 'katadata.co.id',
    ];

    /**
     * Accurately determine if a SERP result URL belongs to the target Website
     * and classify non-own domains into transparent domain groups (competitor, marketplace,
     * directory, social, news, government, other) without ever mislabeling organic marketplaces as ads.
     *
     * @param  list<string>  $trackedCompetitorDomains
     * @param  list<string>  $ignoredDomains
     * @return array{domain: string, category: string, domain_group: string, page_type: string, is_tracked: bool, is_ignored: bool}
     */
    public function classify(
        Website $website,
        string $resultUrl,
        array $trackedCompetitorDomains = [],
        array $ignoredDomains = [],
    ): array {
        $resultHost = $this->extractHost($resultUrl);
        $resultApex = $this->stripCommonPrefix($resultHost);

        $siteHost = $this->extractHost((string) ($website->domain ?: $website->base_url));
        $siteApex = $this->stripCommonPrefix($siteHost);

        $isOwn = false;
        if ($resultHost !== '' && $siteHost !== '') {
            if (
                $resultHost === $siteHost
                || $resultApex === $siteApex
                || str_ends_with($resultHost, '.'.$siteApex)
                || str_ends_with($resultHost, '.'.$siteHost)
            ) {
                $isOwn = true;
            }
        }

        $isIgnored = in_array($resultApex, $ignoredDomains, true) || in_array($resultHost, $ignoredDomains, true);
        $isTracked = ! $isOwn && (in_array($resultApex, $trackedCompetitorDomains, true) || in_array($resultHost, $trackedCompetitorDomains, true));

        $domainGroup = $isOwn
            ? 'own_website'
            : ($isIgnored ? 'other' : $this->classifyExternalDomainGroup($resultApex));

        $category = $isOwn
            ? 'own_website'
            : ($isIgnored ? 'other' : 'competitor');

        return [
            'domain' => $resultHost !== '' ? $resultHost : 'unknown',
            'category' => $category,
            'domain_group' => $domainGroup,
            'page_type' => $this->detectPageType($resultUrl),
            'is_tracked' => $isTracked,
            'is_ignored' => $isIgnored,
        ];
    }

    public function classifyExternalDomainGroup(string $apexHost): string
    {
        if ($apexHost === '') {
            return 'other';
        }

        if ($this->matchesAnyDomain($apexHost, self::MARKETPLACE_DOMAINS)) {
            return 'marketplace';
        }

        if ($this->matchesAnyDomain($apexHost, self::DIRECTORY_DOMAINS)) {
            return 'directory';
        }

        if ($this->matchesAnyDomain($apexHost, self::SOCIAL_DOMAINS)) {
            return 'social';
        }

        if ($this->matchesAnyDomain($apexHost, self::NEWS_DOMAINS)) {
            return 'news';
        }

        if (preg_match('/\.(go\.id|gov|gov\.[a-z]{2}|ac\.id|edu|edu\.[a-z]{2}|sch\.id)$/', $apexHost) === 1) {
            return 'government';
        }

        return 'competitor';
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

    private function extractHost(string $input): string
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            return '';
        }

        if (! preg_match('#^https?://#i', $trimmed)) {
            $trimmed = 'https://'.$trimmed;
        }

        return strtolower((string) parse_url($trimmed, PHP_URL_HOST));
    }

    private function stripCommonPrefix(string $host): string
    {
        return preg_replace('/^(www|m)\./', '', $host) ?? $host;
    }

    /**
     * @param  list<string>  $list
     */
    private function matchesAnyDomain(string $host, array $list): bool
    {
        foreach ($list as $candidate) {
            if ($host === $candidate || str_ends_with($host, '.'.$candidate)) {
                return true;
            }
        }

        return false;
    }
}
