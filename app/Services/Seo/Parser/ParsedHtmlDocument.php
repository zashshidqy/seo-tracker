<?php

namespace App\Services\Seo\Parser;

readonly class ParsedHtmlDocument
{
    /**
     * @param  list<string>  $titles
     * @param  list<string>  $metaDescriptions
     * @param  list<string>  $metaRobots
     * @param  list<string>  $xRobotsTags
     * @param  list<string>  $canonicals
     * @param  array{title: ?string, description: ?string, image: ?string}  $openGraph
     * @param  list<string>  $h1
     * @param  list<string>  $h2
     * @param  list<string>  $h3
     * @param  list<array{level: int, text: string, position?: int}>  $headingSequence
     * @param  list<array{src: string, alt: ?string, has_alt: bool, is_decorative: bool, width: ?int, height: ?int}>  $images
     * @param  list<array{href: string, text: string, is_internal: bool, is_valid_syntax: bool, host: ?string}>  $links
     * @param  list<string>  $redirectChain
     */
    public function __construct(
        public ?int $httpStatus,
        public string $finalUrl,
        public ?string $contentType,
        public array $redirectChain,
        public array $titles,
        public array $metaDescriptions,
        public array $metaRobots,
        public array $xRobotsTags,
        public array $canonicals,
        public array $openGraph,
        public array $h1,
        public array $h2,
        public array $h3,
        public array $headingSequence,
        public string $mainContentText,
        public int $wordCount,
        public string $mainContentConfidence,
        public array $images,
        public array $links,
        public bool $mainContentIdentified = true,
        public ?string $mainContentSelector = null,
        public string $h1Context = 'unavailable',
    ) {}

    public function primaryTitle(): ?string
    {
        return $this->titles[0] ?? null;
    }

    public function primaryMetaDescription(): ?string
    {
        return $this->metaDescriptions[0] ?? null;
    }

    public function primaryCanonical(): ?string
    {
        return $this->canonicals[0] ?? null;
    }

    public function hasNoindexDirective(): bool
    {
        foreach (array_merge($this->metaRobots, $this->xRobotsTags) as $directive) {
            if (preg_match('/\bnoindex\b/i', $directive) === 1) {
                return true;
            }
        }

        return false;
    }
}
