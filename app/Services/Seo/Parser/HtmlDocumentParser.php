<?php

namespace App\Services\Seo\Parser;

use App\Services\Articles\DomainAllowlistService;
use App\Services\Seo\Crawler\CrawlResult;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

class HtmlDocumentParser
{
    public function __construct(private readonly DomainAllowlistService $allowlistService) {}

    public function parseFromCrawlResult(CrawlResult $result): ParsedHtmlDocument
    {
        return $this->parse(
            html: (string) $result->body,
            finalUrl: (string) $result->finalUrl,
            httpStatus: $result->httpStatus,
            contentType: $result->contentType,
            redirectChain: $result->redirectChain,
            xRobotsTags: $result->xRobotsTags,
        );
    }

    /**
     * Tolerantly parse WordPress HTML into structured SEO metadata without retaining raw HTML.
     *
     * @param  list<string>  $redirectChain
     * @param  list<string>  $xRobotsTags
     */
    public function parse(
        string $html,
        string $finalUrl,
        ?int $httpStatus = 200,
        ?string $contentType = 'text/html; charset=UTF-8',
        array $redirectChain = [],
        array $xRobotsTags = [],
    ): ParsedHtmlDocument {
        $previousUseErrors = libxml_use_internal_errors(true);

        try {
            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->resolveExternals = false;
            $dom->substituteEntities = false;

            $preparedHtml = $this->ensureUtf8MetaPrefix($html);
            $dom->loadHTML($preparedHtml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

            $xpath = new DOMXPath($dom);

            $titles = $this->extractTextList($xpath, '//title');
            $metaDescriptions = $this->extractMetaContents($xpath, 'name', 'description');
            $metaRobots = $this->extractMetaContents($xpath, 'name', 'robots');
            $canonicals = $this->extractCanonicals($xpath);

            $openGraph = [
                'title' => $this->extractMetaContents($xpath, 'property', 'og:title')[0] ?? null,
                'description' => $this->extractMetaContents($xpath, 'property', 'og:description')[0] ?? null,
                'image' => $this->extractMetaContents($xpath, 'property', 'og:image')[0] ?? null,
            ];

            [$mainNode, $confidence] = $this->locateMainContentNode($xpath);
            $mainContentText = $mainNode !== null ? $this->extractCleanText($mainNode) : '';
            $wordCount = $mainContentText !== ''
                ? count(preg_split('/\s+/u', $mainContentText, -1, PREG_SPLIT_NO_EMPTY) ?: [])
                : 0;

            [$h1, $h2, $h3, $headingSequence] = $this->extractHeadings($xpath);

            $pageHost = strtolower((string) (parse_url($finalUrl, PHP_URL_HOST) ?? ''));
            $allowedHosts = $this->allowlistService->getAllowedHosts();

            $images = $this->extractImages($xpath, $mainNode);
            $links = $this->extractLinks($xpath, $mainNode, $pageHost, $allowedHosts);

            return new ParsedHtmlDocument(
                httpStatus: $httpStatus,
                finalUrl: $finalUrl,
                contentType: $contentType,
                redirectChain: $redirectChain,
                titles: $titles,
                metaDescriptions: $metaDescriptions,
                metaRobots: $metaRobots,
                xRobotsTags: $xRobotsTags,
                canonicals: $canonicals,
                openGraph: $openGraph,
                h1: $h1,
                h2: $h2,
                h3: $h3,
                headingSequence: $headingSequence,
                mainContentText: $mainContentText,
                wordCount: $wordCount,
                mainContentConfidence: $confidence,
                images: $images,
                links: $links,
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousUseErrors);
        }
    }

    private function ensureUtf8MetaPrefix(string $html): string
    {
        if (trim($html) === '') {
            return '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body></body></html>';
        }

        return '<?xml encoding="utf-8" ?>'.$html;
    }

    /**
     * @return list<string>
     */
    private function extractTextList(DOMXPath $xpath, string $query): array
    {
        $results = [];
        $nodes = $xpath->query($query);

        if ($nodes === false) {
            return $results;
        }

        foreach ($nodes as $node) {
            $text = $this->normalizeWhitespace($node->textContent);
            if ($text !== '') {
                $results[] = $text;
            }
        }

        return $results;
    }

    /**
     * @return list<string>
     */
    private function extractMetaContents(DOMXPath $xpath, string $attrName, string $attrValue): array
    {
        $results = [];
        $nodes = $xpath->query('//meta');

        if ($nodes === false) {
            return $results;
        }

        $target = strtolower($attrValue);

        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            if (strtolower(trim($node->getAttribute($attrName))) !== $target) {
                continue;
            }

            $content = $this->normalizeWhitespace($node->getAttribute('content'));
            if ($content !== '') {
                $results[] = $content;
            }
        }

        return $results;
    }

    /**
     * @return list<string>
     */
    private function extractCanonicals(DOMXPath $xpath): array
    {
        $results = [];
        $nodes = $xpath->query('//link');

        if ($nodes === false) {
            return $results;
        }

        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $relTokens = preg_split('/\s+/', strtolower(trim($node->getAttribute('rel')))) ?: [];
            if (! in_array('canonical', $relTokens, true)) {
                continue;
            }

            $href = trim($node->getAttribute('href'));
            if ($href !== '') {
                $results[] = $href;
            }
        }

        return $results;
    }

    /**
     * @return array{0: ?DOMNode, 1: 'high'|'medium'|'low'}
     */
    private function locateMainContentNode(DOMXPath $xpath): array
    {
        $highConfidenceQueries = [
            '//*[contains(concat(" ", normalize-space(@class), " "), " entry-content ")]',
            '//*[contains(concat(" ", normalize-space(@class), " "), " post-content ")]',
            '//*[contains(concat(" ", normalize-space(@class), " "), " wp-block-post-content ")]',
            '//main//article',
            '//article',
        ];

        foreach ($highConfidenceQueries as $query) {
            $nodes = $xpath->query($query);
            if ($nodes !== false && $nodes->length > 0) {
                $bestNode = $this->pickLargestTextNode($nodes);
                if ($bestNode !== null && $this->extractCleanText($bestNode) !== '') {
                    return [$bestNode, 'high'];
                }
            }
        }

        $mainNodes = $xpath->query('//main');
        if ($mainNodes !== false && $mainNodes->length > 0) {
            $bestMain = $this->pickLargestTextNode($mainNodes);
            if ($bestMain !== null && $this->extractCleanText($bestMain) !== '') {
                return [$bestMain, 'medium'];
            }
        }

        $bodyNodes = $xpath->query('//body');
        if ($bodyNodes !== false && $bodyNodes->length > 0) {
            return [$bodyNodes->item(0), 'low'];
        }

        return [null, 'low'];
    }

    private function pickLargestTextNode(\DOMNodeList $nodes): ?DOMNode
    {
        $best = null;
        $bestLength = -1;

        foreach ($nodes as $node) {
            $len = strlen($this->extractCleanText($node));
            if ($len > $bestLength) {
                $best = $node;
                $bestLength = $len;
            }
        }

        return $best;
    }

    private function extractCleanText(DOMNode $node): string
    {
        $cloned = $node->cloneNode(true);
        if (! $cloned instanceof DOMElement) {
            return $this->normalizeWhitespace($cloned->textContent);
        }

        $ownerDoc = $cloned->ownerDocument;
        if ($ownerDoc !== null) {
            $tempDoc = new DOMDocument('1.0', 'UTF-8');
            $imported = $tempDoc->importNode($cloned, true);
            $tempDoc->appendChild($imported);

            $tempXpath = new DOMXPath($tempDoc);
            $noiseNodes = $tempXpath->query('.//script|.//style|.//noscript|.//nav|.//header|.//footer|.//aside');
            if ($noiseNodes !== false) {
                foreach ($noiseNodes as $noise) {
                    $noise->parentNode?->removeChild($noise);
                }
            }

            return $this->normalizeWhitespace($tempDoc->textContent);
        }

        return $this->normalizeWhitespace($cloned->textContent);
    }

    /**
     * @return array{0: list<string>, 1: list<string>, 2: list<string>, 3: list<array{level: int, text: string}>}
     */
    private function extractHeadings(DOMXPath $xpath): array
    {
        $h1 = [];
        $h2 = [];
        $h3 = [];
        $sequence = [];

        $nodes = $xpath->query('//h1|//h2|//h3|//h4|//h5|//h6');
        if ($nodes === false) {
            return [$h1, $h2, $h3, $sequence];
        }

        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $level = (int) substr(strtolower($node->tagName), 1);
            $text = $this->normalizeWhitespace($node->textContent);

            if ($text === '') {
                continue;
            }

            $sequence[] = ['level' => $level, 'text' => $text];

            if ($level === 1) {
                $h1[] = $text;
            } elseif ($level === 2) {
                $h2[] = $text;
            } elseif ($level === 3) {
                $h3[] = $text;
            }
        }

        return [$h1, $h2, $h3, $sequence];
    }

    /**
     * @return list<array{src: string, alt: ?string, has_alt: bool, is_decorative: bool, width: ?int, height: ?int}>
     */
    private function extractImages(DOMXPath $xpath, ?DOMNode $scopeNode): array
    {
        $images = [];
        $nodes = $scopeNode !== null
            ? $xpath->query('.//img', $scopeNode)
            : $xpath->query('//img');

        if ($nodes === false) {
            return $images;
        }

        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $src = trim($node->getAttribute('src') ?: $node->getAttribute('data-src'));
            $hasAlt = $node->hasAttribute('alt');
            $alt = $hasAlt ? $this->normalizeWhitespace($node->getAttribute('alt')) : null;

            $role = strtolower(trim($node->getAttribute('role')));
            $ariaHidden = strtolower(trim($node->getAttribute('aria-hidden')));
            $class = strtolower($node->getAttribute('class'));
            $dataDecorative = strtolower(trim($node->getAttribute('data-decorative')));

            $isDecorative = in_array($role, ['presentation', 'none'], true)
                || $ariaHidden === 'true'
                || $dataDecorative === 'true'
                || ($hasAlt && $alt === '' && preg_match('/\b(decorative|spacer|divider|ornament)\b/', $class) === 1);

            $widthRaw = trim($node->getAttribute('width'));
            $heightRaw = trim($node->getAttribute('height'));

            $images[] = [
                'src' => $src,
                'alt' => $alt,
                'has_alt' => $hasAlt,
                'is_decorative' => $isDecorative,
                'width' => ctype_digit($widthRaw) ? (int) $widthRaw : null,
                'height' => ctype_digit($heightRaw) ? (int) $heightRaw : null,
            ];
        }

        return $images;
    }

    /**
     * @param  list<string>  $allowedHosts
     * @return list<array{href: string, text: string, is_internal: bool, is_valid_syntax: bool, host: ?string}>
     */
    private function extractLinks(DOMXPath $xpath, ?DOMNode $scopeNode, string $pageHost, array $allowedHosts): array
    {
        $links = [];
        $nodes = $scopeNode !== null
            ? $xpath->query('.//a[@href]', $scopeNode)
            : $xpath->query('//a[@href]');

        if ($nodes === false) {
            return $links;
        }

        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $href = trim($node->getAttribute('href'));
            $text = $this->normalizeWhitespace($node->textContent);

            if ($href === '' || str_starts_with($href, '#')) {
                continue;
            }

            $lowerHref = strtolower($href);
            if (str_starts_with($lowerHref, 'mailto:') || str_starts_with($lowerHref, 'tel:')) {
                $links[] = [
                    'href' => $href,
                    'text' => $text,
                    'is_internal' => false,
                    'is_valid_syntax' => true,
                    'host' => null,
                ];

                continue;
            }

            if (str_starts_with($lowerHref, 'javascript:') || str_starts_with($lowerHref, 'data:')) {
                $links[] = [
                    'href' => $href,
                    'text' => $text,
                    'is_internal' => false,
                    'is_valid_syntax' => false,
                    'host' => null,
                ];

                continue;
            }

            if (str_starts_with($href, '/') && ! str_starts_with($href, '//')) {
                $links[] = [
                    'href' => $href,
                    'text' => $text,
                    'is_internal' => true,
                    'is_valid_syntax' => true,
                    'host' => $pageHost !== '' ? $pageHost : null,
                ];

                continue;
            }

            $candidateUrl = str_starts_with($href, '//') ? 'https:'.$href : $href;
            $parts = parse_url($candidateUrl);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));

            $isValidSyntax = $parts !== false
                && in_array($scheme, ['http', 'https'], true)
                && $host !== ''
                && ! str_contains($candidateUrl, ' ');

            $isInternal = $isValidSyntax && (
                ($pageHost !== '' && $host === $pageHost)
                || ($allowedHosts !== [] && $this->allowlistService->isHostAllowed($host, $allowedHosts))
            );

            $links[] = [
                'href' => $href,
                'text' => $text,
                'is_internal' => $isInternal,
                'is_valid_syntax' => $isValidSyntax,
                'host' => $host !== '' ? $host : null,
            ];
        }

        return $links;
    }

    private function normalizeWhitespace(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
