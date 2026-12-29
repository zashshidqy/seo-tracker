<?php

namespace App\Services\Keywords;

class UnconfiguredCompetitorProvider implements CompetitorProviderInterface
{
    public const UNAVAILABLE_MESSAGE = 'Google Search Console hanya menyediakan data untuk website yang terhubung. Data ranking website lain memerlukan sumber data tambahan.';

    public function name(): string
    {
        return 'unconfigured';
    }

    public function isConfigured(): bool
    {
        return false;
    }

    public function fetchCompetitors(string $keyword, string $location = 'ID', string $device = 'desktop'): array
    {
        return [
            'available' => false,
            'provider' => $this->name(),
            'message' => self::UNAVAILABLE_MESSAGE,
            'items' => [],
        ];
    }
}
