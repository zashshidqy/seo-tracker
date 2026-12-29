<?php

namespace App\Services\Websites;

interface DnsTxtResolverInterface
{
    /**
     * Resolve DNS TXT record values for a domain.
     *
     * @return list<string>
     */
    public function resolveTxt(string $domain): array;
}
