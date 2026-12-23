<?php

namespace App\Services\Ranking;

use App\Enums\SerpCheckStatus;
use App\Enums\SerpDevice;
use App\Models\ManagedKeyword;

/**
 * Default safe SERP provider when no official paid/credit SERP API has been approved and configured.
 * NEVER scrapes Google Search, NEVER fabricates dummy rankings, and NEVER uses GSC Average Position as organic rank.
 */
class UnconfiguredRankingProvider implements RankingProviderInterface
{
    public function providerKey(): string
    {
        return 'unconfigured';
    }

    public function providerLabel(): string
    {
        return 'Belum Dikonfigurasi (Tanpa API SERP Berbayar)';
    }

    public function isConfigured(): bool
    {
        return false;
    }

    public function costNotice(): string
    {
        return 'Pemeriksaan posisi organik Google secara otomatis memerlukan API SERP resmi pihak ketiga (misalnya DataForSEO, Serper, atau SerpApi) yang memiliki kuota/biaya kredit. SEO TRACKER tidak melakukan scraping Google dan tidak mengaktifkan layanan berbayar tanpa persetujuan administrator.';
    }

    public function checkKeyword(ManagedKeyword $keyword, SerpDevice $device): RankingCheckResult
    {
        return new RankingCheckResult(
            status: SerpCheckStatus::Failed,
            provider: $this->providerKey(),
            organicRank: null,
            foundUrl: null,
            foundTitle: null,
            matchedUrls: [],
            totalOrganicResultsChecked: 0,
            errorCode: 'PROVIDER_NOT_CONFIGURED',
            errorMessage: 'Provider SERP API belum dikonfigurasi. Tidak ada data ranking palsu yang dibuat dan status tidak dianggap 30+.',
        );
    }
}
