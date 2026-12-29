<?php

namespace App\Services\Platforms;

use App\Models\User;
use App\Models\Website;

interface WebsiteConnectorInterface
{
    public function supports(Website $website): bool;

    /**
     * Synchronize website pages/articles and update live website health metadata.
     *
     * @return array{
     *     status: string,
     *     pages_discovered: int,
     *     articles_synced: int,
     *     limitations: list<string>,
     *     error: ?string
     * }
     */
    public function syncWebsite(Website $website, ?User $actor = null): array;

    /**
     * Inspect a single public URL safely through the SSRF-hardened crawler.
     *
     * @return array{
     *     ok: bool,
     *     http_status: ?int,
     *     final_url: string,
     *     title: ?string,
     *     meta_description: ?string,
     *     canonical: ?string,
     *     robots: ?string,
     *     h1: list<string>,
     *     headings: list<array{level: int, text: string}>,
     *     content_type: string,
     *     js_rendering_warning: bool,
     *     error: ?string
     * }
     */
    public function inspectPage(string $url): array;
}
