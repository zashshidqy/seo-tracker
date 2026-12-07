<?php

namespace App\Services\Seo\Crawler;

interface DnsResolverInterface
{
    /**
     * Resolve all IPv4 and IPv6 addresses for a given host.
     *
     * @return list<string>
     */
    public function resolveAll(string $host): array;
}
