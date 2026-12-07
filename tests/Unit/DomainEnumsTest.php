<?php

namespace Tests\Unit;

use App\Enums\ArticleSource;
use App\Enums\AuditStatus;
use App\Enums\CheckCategory;
use App\Enums\CheckStatus;
use App\Enums\GscDataState;
use App\Enums\GscReportType;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Enums\SyncStatus;
use App\Models\GscPerformanceRow;
use PHPUnit\Framework\TestCase;

class DomainEnumsTest extends TestCase
{
    public function test_check_categories_total_baseline_weight_equals_one_hundred(): void
    {
        $totalWeight = array_sum(array_map(
            static fn (CheckCategory $category): int => $category->maxWeight(),
            CheckCategory::cases()
        ));

        $this->assertSame(100, $totalWeight);
    }

    public function test_not_applicable_and_error_checks_do_not_count_toward_score_denominator(): void
    {
        $this->assertTrue(CheckStatus::Pass->countsTowardDenominator());
        $this->assertTrue(CheckStatus::Warning->countsTowardDenominator());
        $this->assertTrue(CheckStatus::Fail->countsTowardDenominator());
        $this->assertFalse(CheckStatus::NotApplicable->countsTowardDenominator());
        $this->assertFalse(CheckStatus::Error->countsTowardDenominator());
    }

    public function test_domain_enums_expose_expected_values(): void
    {
        $this->assertSame(['manual', 'csv', 'sitemap', 'wp_api'], ArticleSource::values());
        $this->assertSame(['queued', 'running', 'completed', 'partial', 'failed', 'cancelled', 'blocked'], AuditStatus::values());
        $this->assertSame(['critical', 'high', 'medium', 'low'], IssueSeverity::values());
        $this->assertSame(['open', 'in_progress', 'resolved', 'ignored'], IssueStatus::values());
        $this->assertSame(['queued', 'running', 'completed', 'partial', 'failed'], SyncStatus::values());
        $this->assertSame(['web', 'image', 'video', 'news', 'discover', 'googleNews'], GscReportType::values());
        $this->assertSame(['final', 'all'], GscDataState::values());

        $this->assertTrue(AuditStatus::Blocked->isTerminal());
        $this->assertFalse(AuditStatus::Running->isTerminal());
    }

    public function test_gsc_dimension_hash_is_canonical_and_schema_aware(): void
    {
        $hashFromAssociative = GscPerformanceRow::hashDimensions(
            ['page', 'device'],
            ['device' => 'MOBILE', 'page' => 'https://demo.example.test/post-1']
        );

        $hashFromOrderedList = GscPerformanceRow::hashDimensions(
            ['page', 'device'],
            ['https://demo.example.test/post-1', 'MOBILE']
        );

        $hashDifferentSchemaOrder = GscPerformanceRow::hashDimensions(
            ['device', 'page'],
            ['device' => 'MOBILE', 'page' => 'https://demo.example.test/post-1']
        );

        $this->assertSame($hashFromAssociative, $hashFromOrderedList);
        $this->assertNotSame($hashFromAssociative, $hashDifferentSchemaOrder);
        $this->assertSame(64, strlen($hashFromAssociative));
    }
}
