<?php

namespace Tests\Unit;

use App\Enums\PeriodPreset;
use App\Services\Shared\PeriodRangeService;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class PeriodRangeServiceTest extends TestCase
{
    private PeriodRangeService $service;

    private CarbonImmutable $refNow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PeriodRangeService;
        $this->refNow = CarbonImmutable::parse('2026-12-23 12:00:00', 'Asia/Jakarta');
    }

    public function test_resolves_all_standard_presets_and_default_one_month_accurately(): void
    {
        // Default = 1 Bulan
        $default = $this->service->resolve(null, null, null, 'Asia/Jakarta', null, $this->refNow);
        $this->assertSame(PeriodPreset::OneMonth, $default->preset);
        $this->assertTrue($default->isValid);
        $this->assertSame('2026-11-23', $default->startDate);
        $this->assertSame('2026-12-23', $default->endDate);
        $this->assertSame('2026-10-22', $default->previousStartDate);
        $this->assertSame('2026-11-22', $default->previousEndDate);

        // 1 Minggu = 7 hari inclusive
        $week = $this->service->resolve('7d', null, null, 'Asia/Jakarta', null, $this->refNow);
        $this->assertSame('2026-12-17', $week->startDate);
        $this->assertSame('2026-12-23', $week->endDate);
        $this->assertSame('2026-12-10', $week->previousStartDate);
        $this->assertSame('2026-12-16', $week->previousEndDate);

        // 3 Bulan
        $threeMonths = $this->service->resolve('3m', null, null, 'Asia/Jakarta', null, $this->refNow);
        $this->assertSame('2026-09-23', $threeMonths->startDate);
        $this->assertSame('2026-12-23', $threeMonths->endDate);

        // 6 Bulan
        $sixMonths = $this->service->resolve('6m', null, null, 'Asia/Jakarta', null, $this->refNow);
        $this->assertSame('2026-06-23', $sixMonths->startDate);
        $this->assertSame('2026-12-23', $sixMonths->endDate);

        // 1 Tahun
        $oneYear = $this->service->resolve('1y', null, null, 'Asia/Jakarta', null, $this->refNow);
        $this->assertSame('2025-12-23', $oneYear->startDate);
        $this->assertSame('2026-12-23', $oneYear->endDate);

        // Kustom valid
        $custom = $this->service->resolve('custom', '2026-12-01', '2026-12-15', 'Asia/Jakarta', 16, $this->refNow);
        $this->assertTrue($custom->isValid);
        $this->assertSame('2026-12-01', $custom->startDate);
        $this->assertSame('2026-12-15', $custom->endDate);
        $this->assertSame('2026-11-16', $custom->previousStartDate);
        $this->assertSame('2026-11-30', $custom->previousEndDate);
    }

    public function test_rejects_invalid_custom_date_ranges(): void
    {
        // start > end
        $reversed = $this->service->resolve('custom', '2026-12-20', '2026-12-10', 'Asia/Jakarta', 16, $this->refNow);
        $this->assertFalse($reversed->isValid);
        $this->assertStringContainsString('melebihi tanggal akhir', (string) $reversed->error);

        // Future date
        $future = $this->service->resolve('custom', '2026-12-20', '2026-12-25', 'Asia/Jakarta', 16, $this->refNow);
        $this->assertFalse($future->isValid);
        $this->assertStringContainsString('masa depan', (string) $future->error);

        // Exceeds GSC 16-month history limit
        $tooOld = $this->service->resolve('custom', '2024-01-01', '2026-12-20', 'Asia/Jakarta', 16, $this->refNow);
        $this->assertFalse($tooOld->isValid);
        $this->assertStringContainsString('16 bulan', (string) $tooOld->error);

        // Missing date
        $missing = $this->service->resolve('custom', '2026-12-01', '', 'Asia/Jakarta', 16, $this->refNow);
        $this->assertFalse($missing->isValid);
    }
}
