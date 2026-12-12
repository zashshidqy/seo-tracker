<?php

namespace App\Services\Serp;

class GoogleSearchUrlBuilder
{
    /**
     * Build a safe direct Google Search URL for manual browser verification.
     * Never used for automated scraping or server-side HTTP fetching.
     */
    public static function build(
        string $keyword,
        string $countryCode = 'ID',
        string $languageCode = 'id',
    ): string {
        $query = trim($keyword);
        $gl = strtolower(trim($countryCode)) ?: 'id';
        $hl = strtolower(trim($languageCode)) ?: 'id';

        $params = http_build_query([
            'q' => $query,
            'gl' => $gl,
            'hl' => $hl,
            'pws' => '0',
        ], '', '&', PHP_QUERY_RFC3986);

        return 'https://www.google.com/search?'.$params;
    }
}
