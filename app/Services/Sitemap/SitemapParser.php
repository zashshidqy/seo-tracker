<?php

namespace App\Services\Sitemap;

use DOMDocument;
use DOMElement;
use RuntimeException;

class SitemapParser
{
    /**
     * Safely parse a sitemap XML string into either a sitemapindex or urlset payload.
     * Rejects DTD / external entities (XXE defense).
     *
     * @return array{type: 'sitemapindex'|'urlset', items: list<array{loc: string, lastmod: ?string}>}
     *
     * @throws RuntimeException
     */
    public function parse(string $xml, int $maxBytes = 5_242_880): array
    {
        if (trim($xml) === '') {
            throw new RuntimeException('Konten XML sitemap kosong.');
        }

        if (strlen($xml) > $maxBytes) {
            throw new RuntimeException('Ukuran XML sitemap melebihi batas keamanan maksimal.');
        }

        if (preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i', $xml) === 1) {
            throw new RuntimeException('XML sitemap ditolak karena mengandung deklarasi DOCTYPE/ENTITY (proteksi XXE).');
        }

        $previousUseErrors = libxml_use_internal_errors(true);

        try {
            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->resolveExternals = false;
            $dom->substituteEntities = false;
            $dom->validateOnParse = false;

            $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

            if (! $loaded || $dom->documentElement === null) {
                throw new RuntimeException('XML sitemap tidak valid dan gagal diparsing.');
            }

            $rootName = strtolower($dom->documentElement->localName);

            if ($rootName === 'sitemapindex') {
                return [
                    'type' => 'sitemapindex',
                    'items' => $this->extractNodes($dom->documentElement, 'sitemap'),
                ];
            }

            if ($rootName === 'urlset') {
                return [
                    'type' => 'urlset',
                    'items' => $this->extractNodes($dom->documentElement, 'url'),
                ];
            }

            throw new RuntimeException("Root elemen XML sitemap tidak dikenali: {$rootName}.");
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousUseErrors);
        }
    }

    /**
     * @return list<array{loc: string, lastmod: ?string}>
     */
    private function extractNodes(DOMElement $root, string $entryTagName): array
    {
        $items = [];

        foreach ($root->childNodes as $child) {
            if (! $child instanceof DOMElement || strtolower($child->localName) !== $entryTagName) {
                continue;
            }

            $loc = null;
            $lastmod = null;

            foreach ($child->childNodes as $field) {
                if (! $field instanceof DOMElement) {
                    continue;
                }

                $fieldName = strtolower($field->localName);
                $text = trim($field->textContent);

                if ($fieldName === 'loc' && $text !== '') {
                    $loc = $text;
                } elseif ($fieldName === 'lastmod' && $text !== '') {
                    $lastmod = $text;
                }
            }

            if ($loc !== null) {
                $items[] = [
                    'loc' => $loc,
                    'lastmod' => $lastmod,
                ];
            }
        }

        return $items;
    }
}
