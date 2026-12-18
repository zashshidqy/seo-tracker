<?php

namespace App\Console\Commands;

use App\Services\Articles\DomainAllowlistService;
use App\Services\Google\OAuth\GoogleOAuthService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class DeploymentReadinessCheckCommand extends Command
{
    protected $signature = 'app:readiness-check {--strict : Exit with non-zero code when any FAIL check is found}';

    protected $description = 'Verify runtime security, database, queue, and configuration readiness against docs/19_DEPLOYMENT_CHECKLIST.md (never prints secrets)';

    public function handle(
        DomainAllowlistService $allowlistService,
        GoogleOAuthService $oauthService,
    ): int {
        $rows = [];
        $hasFail = false;

        $addCheck = function (string $name, string $status, string $detail) use (&$rows, &$hasFail): void {
            if ($status === 'FAIL') {
                $hasFail = true;
            }
            $rows[] = [$name, $status, $detail];
        };

        // 1. PHP Version & Required Extensions
        $phpOk = version_compare(PHP_VERSION, '8.3.0', '>=');
        $addCheck('PHP Version (>= 8.3)', $phpOk ? 'PASS' : 'FAIL', PHP_VERSION);

        $requiredExtensions = ['pdo', 'mbstring', 'openssl', 'xml', 'dom', 'curl', 'zip'];
        $missingExt = array_values(array_filter(
            $requiredExtensions,
            static fn (string $ext): bool => ! extension_loaded($ext)
        ));
        $addCheck(
            'PHP Extensions',
            $missingExt === [] ? 'PASS' : 'FAIL',
            $missingExt === [] ? implode(', ', $requiredExtensions) : 'Missing: '.implode(', ', $missingExt)
        );

        // 2. App Key & Debug Mode Safety
        $hasAppKey = filled(config('app.key'));
        $addCheck('APP_KEY Configured', $hasAppKey ? 'PASS' : 'FAIL', $hasAppKey ? 'Set (redacted)' : 'Missing APP_KEY');

        $isProd = app()->environment('production');
        $debugOn = (bool) config('app.debug');
        $debugStatus = ($isProd && $debugOn) ? 'FAIL' : ($debugOn ? 'WARN' : 'PASS');
        $addCheck('APP_ENV / APP_DEBUG', $debugStatus, sprintf('env=%s, debug=%s', app()->environment(), $debugOn ? 'true' : 'false'));

        // 3. APP_URL HTTPS & Session Cookie Hardening
        $appUrl = (string) config('app.url', '');
        $urlIsHttps = str_starts_with($appUrl, 'https://');
        $urlStatus = ($isProd && ! $urlIsHttps) ? 'FAIL' : ($urlIsHttps ? 'PASS' : 'WARN');
        $addCheck('APP_URL Scheme', $urlStatus, $appUrl !== '' ? $appUrl : 'Missing APP_URL');

        $httpOnly = (bool) config('session.http_only', true);
        $sameSite = (string) config('session.same_site', '');
        $secureCookie = (bool) config('session.secure', false);
        $sessionOk = $httpOnly && in_array($sameSite, ['lax', 'strict'], true) && (! $isProd || $secureCookie);
        $addCheck(
            'Session Cookie Flags',
            $sessionOk ? 'PASS' : 'WARN',
            sprintf('http_only=%d, secure=%d, same_site=%s', $httpOnly ? 1 : 0, $secureCookie ? 1 : 0, $sameSite)
        );

        // 3b. Storage & Built Frontend Assets
        $storageWritable = is_writable(storage_path()) && is_writable(base_path('bootstrap/cache'));
        $addCheck('Writable Storage & Cache', $storageWritable ? 'PASS' : 'FAIL', $storageWritable ? 'storage/ & bootstrap/cache writable' : 'Check directory permissions');

        $hasViteManifest = is_file(public_path('build/manifest.json'));
        $addCheck('Frontend Vite Assets', $hasViteManifest ? 'PASS' : 'WARN', $hasViteManifest ? 'public/build/manifest.json present' : 'Run npm run build');

        // 4. Database Connectivity & Core Tables
        try {
            DB::connection()->getPdo();
            $hasCoreTables = Schema::hasTable('users')
                && Schema::hasTable('articles')
                && Schema::hasTable('audits')
                && Schema::hasTable('gsc_connections');
            $addCheck('Database & Core Schema', $hasCoreTables ? 'PASS' : 'FAIL', DB::getDefaultConnection());
        } catch (Throwable) {
            $addCheck('Database & Core Schema', 'FAIL', 'Database connection failed');
        }

        // 5. Queue Driver & Failed Jobs
        $queueDriver = (string) config('queue.default', 'sync');
        $failedCount = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $queueStatus = ($isProd && $queueDriver === 'sync') ? 'FAIL' : ($failedCount > 0 ? 'WARN' : 'PASS');
        $addCheck('Queue & Failed Jobs', $queueStatus, "driver={$queueDriver}, failed_jobs={$failedCount}");

        // 6. Domain Allowlist
        $allowedHosts = $allowlistService->getAllowedHosts();
        $addCheck(
            'Domain Allowlist',
            $allowedHosts !== [] ? 'PASS' : 'WARN',
            $allowedHosts !== [] ? count($allowedHosts).' host configured' : 'PENDING COMPANY CONFIGURATION'
        );

        // 7. Google OAuth Configuration (never prints credentials)
        $addCheck(
            'Google OAuth 2.0 (Read-Only)',
            $oauthService->isConfigured() ? 'PASS' : 'WARN',
            $oauthService->isConfigured() ? 'Configured (credentials redacted)' : 'PENDING COMPANY CONFIGURATION'
        );

        $this->table(['Check', 'Status', 'Detail'], $rows);

        if ($hasFail && $this->option('strict')) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
