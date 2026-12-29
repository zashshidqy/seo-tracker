<?php

namespace App\Services\Websites;

class NativeDnsTxtResolver implements DnsTxtResolverInterface
{
    /**
     * @return list<string>
     */
    public function resolveTxt(string $domain): array
    {
        $records = @dns_get_record($domain, DNS_TXT);
        if (! is_array($records)) {
            return [];
        }

        $values = [];
        foreach ($records as $record) {
            $txt = trim((string) ($record['txt'] ?? ''));
            if ($txt !== '') {
                $values[] = $txt;
            }
        }

        return $values;
    }
}
