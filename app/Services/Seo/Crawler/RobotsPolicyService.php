<?php

namespace App\Services\Seo\Crawler;

class RobotsPolicyService
{
    /**
     * Evaluate whether a path (with optional query string) is allowed under robots.txt content
     * following RFC 9309 longest-match precedence for specific User-Agent group or wildcard (*).
     */
    public function isAllowed(string $robotsTxt, string $pathAndQuery, string $userAgent = 'SEOTrackerBot'): bool
    {
        $targetPath = $pathAndQuery !== '' ? $pathAndQuery : '/';
        if (! str_starts_with($targetPath, '/')) {
            $targetPath = '/'.$targetPath;
        }

        $productToken = strtolower(explode('/', trim($userAgent))[0]);
        $groups = $this->parseGroups($robotsTxt);

        $applicableRules = [];

        foreach ($groups as $group) {
            foreach ($group['agents'] as $agent) {
                if ($agent === $productToken) {
                    $applicableRules = array_merge($applicableRules, $group['rules']);
                }
            }
        }

        if ($applicableRules === []) {
            foreach ($groups as $group) {
                if (in_array('*', $group['agents'], true)) {
                    $applicableRules = array_merge($applicableRules, $group['rules']);
                }
            }
        }

        if ($applicableRules === []) {
            return true;
        }

        $bestMatchLength = -1;
        $bestDirective = 'allow';

        foreach ($applicableRules as $rule) {
            $pattern = $rule['path'];

            if ($pattern === '') {
                continue;
            }

            if (! $this->pathMatchesPattern($targetPath, $pattern)) {
                continue;
            }

            $matchWeight = strlen($pattern);
            if ($matchWeight > $bestMatchLength || ($matchWeight === $bestMatchLength && $rule['type'] === 'allow')) {
                $bestMatchLength = $matchWeight;
                $bestDirective = $rule['type'];
            }
        }

        return $bestDirective !== 'disallow';
    }

    /**
     * @return list<array{agents: list<string>, rules: list<array{type: 'allow'|'disallow', path: string}>}>
     */
    private function parseGroups(string $robotsTxt): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $robotsTxt) ?: [];
        $groups = [];
        $currentAgents = [];
        $currentRules = [];
        $seenRuleInGroup = false;

        foreach ($lines as $rawLine) {
            $line = trim((string) preg_replace('/#.*$/', '', $rawLine));
            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }

            [$directive, $value] = array_map('trim', explode(':', $line, 2));
            $directive = strtolower($directive);

            if ($directive === 'user-agent') {
                if ($seenRuleInGroup && $currentAgents !== []) {
                    $groups[] = ['agents' => $currentAgents, 'rules' => $currentRules];
                    $currentAgents = [];
                    $currentRules = [];
                    $seenRuleInGroup = false;
                }

                if ($value !== '') {
                    $currentAgents[] = strtolower($value);
                }

                continue;
            }

            if (($directive === 'disallow' || $directive === 'allow') && $currentAgents !== []) {
                $seenRuleInGroup = true;
                $currentRules[] = [
                    'type' => $directive,
                    'path' => $value,
                ];
            }
        }

        if ($currentAgents !== []) {
            $groups[] = ['agents' => $currentAgents, 'rules' => $currentRules];
        }

        return $groups;
    }

    private function pathMatchesPattern(string $path, string $pattern): bool
    {
        $hasEndAnchor = str_ends_with($pattern, '$');
        $rawPattern = $hasEndAnchor ? substr($pattern, 0, -1) : $pattern;

        $quoted = preg_quote($rawPattern, '#');
        $regex = '#^'.str_replace('\*', '.*', $quoted).($hasEndAnchor ? '$' : '').'#';

        return preg_match($regex, $path) === 1;
    }
}
