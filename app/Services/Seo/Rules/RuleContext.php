<?php

namespace App\Services\Seo\Rules;

use App\Models\Article;
use App\Services\Seo\Crawler\CrawlResult;
use App\Services\Seo\Parser\ParsedHtmlDocument;

readonly class RuleContext
{
    /**
     * @param  list<string>|null  $sitemapNormalizedUrls
     */
    public function __construct(
        public Article $article,
        public ParsedHtmlDocument $document,
        public CrawlResult $crawlResult,
        public ?array $sitemapNormalizedUrls = null,
    ) {}

    public function focusKeyword(): ?string
    {
        $keyword = trim((string) ($this->article->focus_keyword ?? ''));

        return $keyword !== '' ? $keyword : null;
    }
}
