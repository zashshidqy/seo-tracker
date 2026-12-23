<?php

namespace Tests\Unit;

use App\Services\Ranking\SerpUrlMatcher;
use PHPUnit\Framework\TestCase;

class SerpUrlMatcherTest extends TestCase
{
    private SerpUrlMatcher $matcher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->matcher = new SerpUrlMatcher;
    }

    public function test_excludes_ads_and_sponsored_results_and_matches_exact_target_article_with_normalization(): void
    {
        $rawItems = [
            ['type' => 'ad', 'position' => 1, 'url' => 'https://asatechid.com/panduan-kunci-kartu-hotel', 'title' => 'Ad'],
            ['type' => 'sponsored', 'is_organic' => false, 'position' => 2, 'url' => 'https://competitor.com/ad'],
            ['type' => 'organic', 'absolute_position' => 3, 'url' => 'https://competitor.com/guide-1', 'title' => 'Comp 1'],
            ['type' => 'organic', 'absolute_position' => 4, 'url' => 'https://asatechid.com/harga-cctv/', 'title' => 'Other Company Article'],
            [
                'type' => 'organic',
                'absolute_position' => 6,
                'url' => 'http://www.asatechid.com/panduan-kunci-kartu-hotel/?utm_source=google&fbclid=abc123#section-1',
                'title' => 'Panduan Memilih Kunci Kartu Hotel',
            ],
        ];

        $result = $this->matcher->matchOrganicResults(
            $rawItems,
            ['https://asatechid.com/panduan-kunci-kartu-hotel'],
            'asatechid.com'
        );

        // 2 ads excluded -> 3 organic items counted -> other article is #2 (domain_rank), target article is #3!
        $this->assertSame(3, $result['total_organic_checked']);
        $this->assertTrue($result['target_found']);
        $this->assertSame(3, $result['target_rank']);
        $this->assertSame(6, $result['target_absolute_position']);
        $this->assertSame(2, $result['domain_rank']);
    }

    public function test_does_not_mistake_different_article_on_same_domain_as_target_article(): void
    {
        $rawItems = [
            ['type' => 'organic', 'url' => 'https://competitor.com/a'],
            ['type' => 'organic', 'url' => 'https://asatechid.com/artikel-berbeda'],
            ['type' => 'organic', 'url' => 'https://asatechid.com/panduan-kunci-kartu-hotel-versi-lain'],
        ];

        $result = $this->matcher->matchOrganicResults(
            $rawItems,
            ['https://asatechid.com/panduan-kunci-kartu-hotel'],
            'asatechid.com'
        );

        $this->assertFalse($result['target_found']);
        $this->assertNull($result['target_rank']);
        // Domain rank is tracked separately at #2, NEVER assigned to target_rank.
        $this->assertSame(2, $result['domain_rank']);
    }

    public function test_matches_canonical_url_and_redirect_final_url(): void
    {
        $rawItems = [
            ['type' => 'organic', 'url' => 'https://competitor.com/top'],
            [
                'type' => 'organic',
                'url' => 'https://asatechid.com/old-slug?gclid=xyz',
                'final_url' => 'https://asatechid.com/canonical-kunci-hotel/',
                'title' => 'Redirected Article',
            ],
        ];

        $result = $this->matcher->matchOrganicResults(
            $rawItems,
            [
                'https://asatechid.com/panduan-kunci-hotel',
                'https://asatechid.com/canonical-kunci-hotel',
            ],
            'asatechid.com'
        );

        $this->assertTrue($result['target_found']);
        $this->assertSame(2, $result['target_rank']);
        $this->assertSame('https://asatechid.com/canonical-kunci-hotel/', $result['target_matched_url']);
    }
}
