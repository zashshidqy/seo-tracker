<?php

namespace App\Services\Serp;

class UnconfiguredSerpProvider implements SerpProviderInterface
{
    public function identifier(): string
    {
        return 'none';
    }

    public function key(): string
    {
        return 'none';
    }

    public function name(): string
    {
        return 'Belum Dikonfigurasi';
    }

    public function isConfigured(): bool
    {
        return false;
    }

    public function search(
        string $keyword,
        string $country = 'ID',
        string $language = 'id',
        string $device = 'desktop',
        int $limit = 20,
        ?string $location = null,
    ): array {
        return [
            'ok' => false,
            'provider' => 'none',
            'status' => 'unconfigured',
            'message' => 'SERP provider belum dikonfigurasi. Data kompetitor dan posisi organik snapshot belum tersedia.',
            'results' => [],
        ];
    }
}
