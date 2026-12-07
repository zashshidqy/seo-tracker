<?php

namespace Tests\Unit;

use App\Services\Seo\Crawler\RobotsPolicyService;
use PHPUnit\Framework\TestCase;

class RobotsPolicyTest extends TestCase
{
    public function test_respects_disallow_and_longest_match_allow_precedence(): void
    {
        $policy = new RobotsPolicyService;

        $robotsTxt = <<<'TXT'
User-agent: *
Disallow: /private/
Disallow: /wp-admin/
Allow: /private/public-article

User-agent: SEOTrackerBot
Disallow: /blocked-for-tracker
TXT;

        // Specific User-Agent group overrides wildcard (*).
        $this->assertFalse($policy->isAllowed($robotsTxt, '/blocked-for-tracker/page', 'SEOTrackerBot/1.0'));
        $this->assertTrue($policy->isAllowed($robotsTxt, '/private/secret', 'SEOTrackerBot/1.0'));

        // Wildcard group applies to other bots.
        $this->assertFalse($policy->isAllowed($robotsTxt, '/private/secret', 'OtherBot/1.0'));
        $this->assertTrue($policy->isAllowed($robotsTxt, '/private/public-article', 'OtherBot/1.0'));
        $this->assertFalse($policy->isAllowed($robotsTxt, '/wp-admin/index.php', 'OtherBot/1.0'));
        $this->assertTrue($policy->isAllowed($robotsTxt, '/articles/seo-guide', 'OtherBot/1.0'));
    }

    public function test_supports_wildcards_and_end_anchor(): void
    {
        $policy = new RobotsPolicyService;

        $robotsTxt = <<<'TXT'
User-agent: *
Disallow: /*?preview=true$
TXT;

        $this->assertFalse($policy->isAllowed($robotsTxt, '/artikel?preview=true', 'SEOTrackerBot/1.0'));
        $this->assertTrue($policy->isAllowed($robotsTxt, '/artikel?preview=true&extra=1', 'SEOTrackerBot/1.0'));
    }
}
