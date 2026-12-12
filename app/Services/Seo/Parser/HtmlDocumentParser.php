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
    /**
     * Exact CSS class tokens identifying hidden elements (never matched as arbitrary substrings
     * so wrapper classes like `page-header-hidden` are not falsely excluded).
     *
     * @var list<string>
     */
    private const HIDDEN_CLASS_TOKENS = [
        'hidden',
        'd-none',
        'sr-only',
        'visually-hidden',
        'screen-reader-text',
        'elementor-hidden-desktop',
        'elementor-screen-only',
    ];

    /**
     * Exact CSS class/id tokens identifying non-article chrome (navigation, sidebar, footer,
     * widgets, breadcrumbs, related posts, comments, popups, modals, ads, share boxes).
     *
     * @var list<string>
     */
    private const EXCLUDED_CONTAINER_TOKENS = [
        'site-header',
        'masthead',
        'main-header',
        'top-header',
        'global-header',
        'main-navigation',
        'site-navigation',
        'navbar',
        'offcanvas',
        'offcanvas-header',
        'site-footer',
        'entry-footer',
        'footer-wrapper',
        'footer-elementor',
        'footer-elementor-wrapper',
        'footer-widgets',
        'sidebar',
        'secondary',
        'widget',
        'widget-area',
        'widgets',
        'textwidget',
        'breadcrumb',
        'breadcrumbs',
        'yoast-breadcrumb',
        'related-posts',
        'related-articles',
        'related-post',
        'recommended-articles',
        'recommended-posts',
        'yarpp-related',
        'jp-relatedposts',
        'comments',
        'comments-area',
        'comment-respond',
        'comment-list',
        'post-navigation',
        'nav-links',
        'pagination',
        'popup',
        'modal',
        'modal-header',
        'modal-content',
        'modal-dialog',
        'elementor-popup-modal',
        'ad',
        'ads',
        'adsense',
        'advertisement',
        'ad-container',
        'sponsored',
        'share-buttons',
        'sharedaddy',
        'social-share',
        'author-box',
        'author-bio',
    ];

    /**
     * ARIA roles that never belong to main article prose.
     *
     * @var list<string>
     */
    private const EXCLUDED_ROLES = [
        'navigation',
        'complementary',
        'contentinfo',
        'banner',
        'dialog',
        'alertdialog',
        'search',
    ];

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

            [$mainNode, $confidence, $mainContentSelector, $mainContentIdentified] = $this->locateMainContentNode($xpath);
            $mainContentText = $mainNode !== null ? $this->extractCleanText($mainNode) : '';
            $wordCount = $mainContentText !== ''
                ? count(preg_split('/\s+/u', $mainContentText, -1, PREG_SPLIT_NO_EMPTY) ?: [])
                : 0;

            [$h1, $h2, $h3, $headingSequence, $h1Context] = $this->extractHeadings(
                $xpath,
                $mainNode,
                $mainContentIdentified
            );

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
                mainContentIdentified: $mainContentIdentified,
                mainContentSelector: $mainContentSelector,
                h1Context: $h1Context,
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
     * @return array{0: ?DOMNode, 1: 'high'|'medium'|'low', 2: ?string, 3: bool}
     */
    private function locateMainContentNode(DOMXPath $xpath): array
    {
        $highConfidenceQueries = [
            '.entry-content' => '//*[contains(concat(" ", normalize-space(@class), " "), " entry-content ")]',
            '.post-content' => '//*[contains(concat(" ", normalize-space(@class), " "), " post-content ")]',
            '.article-content' => '//*[contains(concat(" ", normalize-space(@class), " "), " article-content ")]',
            '.wp-block-post-content' => '//*[contains(concat(" ", normalize-space(@class), " "), " wp-block-post-content ")]',
            '[itemprop="articleBody"]' => '//*[@itemprop="articleBody"]',
            '.elementor-widget-theme-post-content' => '//*[contains(concat(" ", normalize-space(@class), " "), " elementor-widget-theme-post-content ")]',
            'main article' => '//main//article',
            'article' => '//article',
        ];

        foreach ($highConfidenceQueries as $selectorLabel => $query) {
            $nodes = $xpath->query($query);
            if ($nodes !== false && $nodes->length > 0) {
                $bestNode = $this->pickLargestValidContentNode($nodes);
                if ($bestNode !== null && $this->extractCleanText($bestNode) !== '') {
                    return [$bestNode, 'high', $selectorLabel, true];
                }
            }
        }

        $mainNodes = $xpath->query('//main');
        if ($mainNodes !== false && $mainNodes->length > 0) {
            $bestMain = $this->pickLargestValidContentNode($mainNodes);
            if ($bestMain !== null && $this->extractCleanText($bestMain) !== '') {
                return [$bestMain, 'medium', 'main', true];
            }
        }

        $bodyNodes = $xpath->query('//body');
        if ($bodyNodes !== false && $bodyNodes->length > 0) {
            return [$bodyNodes->item(0), 'low', null, false];
        }

        return [null, 'low', null, false];
    }

    private function pickLargestValidContentNode(\DOMNodeList $nodes): ?DOMNode
    {
        $best = null;
        $bestLength = -1;

        foreach ($nodes as $node) {
            if ($node instanceof DOMElement && ($this->isHiddenElement($node) || $this->isInsideExcludedContainer($node, null, true))) {
                continue;
            }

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
     * Extract article headings strictly from the identified main content container (never global nav/sidebar/footer),
     * while resolving the WordPress article title H1 context when rendered outside `.entry-content`.
     *
     * @return array{
     *     0: list<string>,
     *     1: list<string>,
     *     2: list<string>,
     *     3: list<array{level: int, text: string, position: int}>,
     *     4: 'in_content'|'outside_content'|'unavailable'
     * }
     */
    private function extractHeadings(DOMXPath $xpath, ?DOMNode $mainNode, bool $mainContentIdentified): array
    {
        $h1 = [];
        $h2 = [];
        $h3 = [];
        $sequence = [];
        $seenNodeIds = [];
        $h1Context = 'unavailable';

        if ($mainContentIdentified && $mainNode !== null) {
            $nodes = $xpath->query('.//h1|.//h2|.//h3|.//h4|.//h5|.//h6', $mainNode);
            if ($nodes !== false) {
                $position = 0;

                foreach ($nodes as $node) {
                    if (! $node instanceof DOMElement) {
                        continue;
                    }

                    $nodeId = spl_object_id($node);
                    if (isset($seenNodeIds[$nodeId])) {
                        continue;
                    }
                    $seenNodeIds[$nodeId] = true;

                    if ($this->isExcludedHeadingNode($node, $mainNode)) {
                        continue;
                    }

                    $level = (int) substr(strtolower($node->tagName), 1);
                    $text = $this->normalizeWhitespace($node->textContent);

                    if (! $this->isMeaningfulHeadingText($text)) {
                        continue;
                    }

                    $position++;
                    $sequence[] = [
                        'level' => $level,
                        'text' => $text,
                        'position' => $position,
                    ];

                    if ($level === 1) {
                        $h1[] = $text;
                    } elseif ($level === 2) {
                        $h2[] = $text;
                    } elseif ($level === 3) {
                        $h3[] = $text;
                    }
                }
            }
        }

        if ($h1 !== []) {
            $h1Context = 'in_content';
        } else {
            $externalH1 = $this->extractArticleHeaderH1($xpath, $mainNode, $seenNodeIds);
            if ($externalH1 !== []) {
                $h1 = $externalH1;
                $h1Context = 'outside_content';
            }
        }

        return [$h1, $h2, $h3, $sequence, $h1Context];
    }

    /**
     * Resolve authentic article title H1 rendered by WordPress themes outside `.entry-content`
     * (e.g., `<article><header class="entry-header"><h1>...</h1></header></article>` or `.pageheader-title`),
     * strictly excluding global header/nav/sidebar/footer/widget/modal H1s.
     *
     * @param  array<int, bool>  $seenNodeIds
     * @return list<string>
     */
    private function extractArticleHeaderH1(DOMXPath $xpath, ?DOMNode $mainNode, array $seenNodeIds): array
    {
        $scopes = [];

        if ($mainNode !== null) {
            $articleAncestor = $this->findAncestorByTag($mainNode, 'article');
            if ($articleAncestor !== null) {
                $scopes[] = $articleAncestor;
            }

            $mainAncestor = $this->findAncestorByTag($mainNode, 'main');
            if ($mainAncestor !== null) {
                $scopes[] = $mainAncestor;
            }
        }

        // Document fallback for WordPress themes that render `.page-header > .pageheader-title > h1` outside `<article>`
        $scopes[] = null;

        foreach ($scopes as $scope) {
            $nodes = $scope !== null
                ? $xpath->query('.//h1', $scope)
                : $xpath->query('//h1');

            if ($nodes === false || $nodes->length === 0) {
                continue;
            }

            $found = [];
            foreach ($nodes as $node) {
                if (! $node instanceof DOMElement) {
                    continue;
                }

                $nodeId = spl_object_id($node);
                if (isset($seenNodeIds[$nodeId])) {
                    continue;
                }

                if ($this->isExcludedHeadingNode($node, $scope)) {
                    continue;
                }

                $text = $this->normalizeWhitespace($node->textContent);
                if (! $this->isMeaningfulHeadingText($text)) {
                    continue;
                }

                $seenNodeIds[$nodeId] = true;
                $found[] = $text;
            }

            if ($found !== []) {
                return $found;
            }
        }

        return [];
    }

    private function isExcludedHeadingNode(DOMElement $node, ?DOMNode $stopBoundary): bool
    {
        if ($this->isHiddenElement($node)) {
            return true;
        }

        return $this->isInsideExcludedContainer($node, $stopBoundary, false);
    }

    private function isHiddenElement(DOMElement $node): bool
    {
        $current = $node;

        while ($current instanceof DOMElement) {
            if ($current->hasAttribute('hidden')) {
                return true;
            }

            if (strtolower(trim($current->getAttribute('aria-hidden'))) === 'true') {
                return true;
            }

            $style = strtolower($current->getAttribute('style'));
            if ($style !== '' && preg_match('/(?:display\s*:\s*none|visibility\s*:\s*hidden)/i', $style) === 1) {
                return true;
            }

            foreach ($this->extractTokens($current->getAttribute('class')) as $token) {
                if (in_array($token, self::HIDDEN_CLASS_TOKENS, true)) {
                    return true;
                }
            }

            $current = $current->parentNode;
        }

        return false;
    }

    private function isInsideExcludedContainer(DOMElement $node, ?DOMNode $stopBoundary, bool $checkAncestorsOnly): bool
    {
        $current = $checkAncestorsOnly ? $node->parentNode : $node;

        while ($current instanceof DOMElement) {
            if ($stopBoundary !== null && $current->isSameNode($stopBoundary)) {
                break;
            }

            $tag = strtolower($current->tagName);

            if (in_array($tag, ['nav', 'aside', 'footer', 'form', 'dialog', 'template', 'noscript'], true)) {
                return true;
            }

            // Exclude global site <header>, but preserve article-level <header> inside <article> (e.g. entry-header)
            if ($tag === 'header' && $this->isGlobalSiteHeader($current)) {
                return true;
            }

            $role = strtolower(trim($current->getAttribute('role')));
            if ($role !== '' && in_array($role, self::EXCLUDED_ROLES, true)) {
                return true;
            }

            $tokens = array_merge(
                $this->extractTokens($current->getAttribute('class')),
                $this->extractTokens($current->getAttribute('id'))
            );

            foreach ($tokens as $token) {
                if (in_array($token, self::EXCLUDED_CONTAINER_TOKENS, true)) {
                    return true;
                }
            }

            $current = $current->parentNode;
        }

        return false;
    }

    private function isGlobalSiteHeader(DOMElement $header): bool
    {
        // If <header> is inside <article>, treat it as article header unless explicitly marked as global nav/site header.
        $insideArticle = $this->findAncestorByTag($header, 'article') !== null;
        $tokens = array_merge(
            $this->extractTokens($header->getAttribute('class')),
            $this->extractTokens($header->getAttribute('id'))
        );

        foreach ($tokens as $token) {
            if (in_array($token, ['site-header', 'masthead', 'main-header', 'top-header', 'global-header', 'navbar', 'offcanvas-header'], true)) {
                return true;
            }
        }

        if ($insideArticle) {
            return false;
        }

        // Any <header> outside <article> is treated as site-level header chrome.
        return true;
    }

    private function findAncestorByTag(DOMNode $node, string $targetTag): ?DOMElement
    {
        $target = strtolower($targetTag);
        $current = $node->parentNode;

        while ($current instanceof DOMElement) {
            if (strtolower($current->tagName) === $target) {
                return $current;
            }
            $current = $current->parentNode;
        }

        return null;
    }

    private function isMeaningfulHeadingText(string $text): bool
    {
        return $text !== '' && preg_match('/[\p{L}\p{N}]/u', $text) === 1;
    }

    /**
     * @return list<string>
     */
    private function extractTokens(string $raw): array
    {
        $trimmed = strtolower(trim($raw));
        if ($trimmed === '') {
            return [];
        }

        return array_values(array_filter(preg_split('/\s+/', $trimmed) ?: [], static fn (string $t): bool => $t !== ''));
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
