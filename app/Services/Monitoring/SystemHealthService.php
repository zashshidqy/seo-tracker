<?php

namespace App\Services\Monitoring;

use App\Enums\AuditStatus;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Enums\SyncStatus;
use App\Models\ApplicationSetting;
use App\Models\Article;
use App\Models\Audit;
use App\Models\GscConnection;
use App\Models\GscSyncRun;
use App\Models\SeoIssue;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class SystemHealthService
{
    /**
     * Collect real, read-only system & integration health indicators.
     * Never fabricates metrics and never exposes OAuth tokens, passwords, or secrets.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $checkedAt = now();
        $database = $this->checkDatabase();
        $google = $this->checkGoogleConnection();
        $wordpress = $this->checkWordPress();
        $queue = $this->checkQueue();
        $syncAudit = $this->checkSyncAndAudit();

        $app = [
            'status' => 'Connected',
            'variant' => 'pass',
            'dot' => 'pass',
            'summary' => 'Aplikasi berjalan normal',
            'environment' => app()->environment(),
            'php_version' => PHP_VERSION,
            'timezone' => (string) config('app.timezone', 'Asia/Jakarta'),
        ];

        $overall = $this->resolveOverallStatus([
            $database['status'],
            $google['status'],
            $wordpress['status'],
            $queue['status'],
            $syncAudit['status'],
        ]);

        return [
            'checked_at' => $checkedAt,
            'overall' => $overall,
            'app' => $app,
            'database' => $database,
            'google' => $google,
            'wordpress' => $wordpress,
            'queue' => $queue,
            'sync_audit' => $syncAudit,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function checkDatabase(): array
    {
        $driver = (string) config('database.default', 'mysql');
        $start = hrtime(true);

        try {
            DB::select('select 1');
            $latencyMs = round((hrtime(true) - $start) / 1_000_000, 1);

            return [
                'status' => 'Connected',
                'variant' => 'pass',
                'dot' => 'pass',
                'driver' => $driver,
                'latency_ms' => $latencyMs,
                'summary' => "Database ({$driver}) responsif ({$latencyMs} ms)",
                'error_message' => null,
            ];
        } catch (Throwable) {
            return [
                'status' => 'Error',
                'variant' => 'fail',
                'dot' => 'fail',
                'driver' => $driver,
                'latency_ms' => null,
                'summary' => 'Koneksi database gagal diakses',
                'error_message' => 'Server tidak dapat menghubungi database. Periksa layanan database atau konfigurasi koneksi.',
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function checkGoogleConnection(): array
    {
        $oauthConfigured = filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'));

        $connection = GscConnection::query()
            ->whereNull('disconnected_at')
            ->latest('connected_at')
            ->first();

        if ($connection === null) {
            return [
                'status' => 'Disconnected',
                'variant' => 'neutral',
                'dot' => 'neutral',
                'is_connected' => false,
                'oauth_configured' => $oauthConfigured,
                'auth_status' => $oauthConfigured
                    ? 'Belum Terautentikasi (OAuth belum dihubungkan)'
                    : 'Kredensial OAuth belum dikonfigurasi di server',
                'token_status' => 'Tidak ada token aktif',
                'needs_reauth' => false,
                'property_url' => null,
                'connected_at' => null,
                'last_sync_at' => null,
                'last_sync_status' => null,
                'rows_received' => null,
                'friendly_error' => null,
                'summary' => 'Google Search Console belum terhubung',
            ];
        }

        $latestRun = GscSyncRun::query()
            ->where('connection_id', $connection->id)
            ->latest('id')
            ->first();

        $tokenPayload = $connection->encrypted_token;
        $hasRefreshToken = is_array($tokenPayload) && filled($tokenPayload['refresh_token'] ?? null);
        $expiresAt = $connection->token_expires_at;
        $isExpired = $expiresAt instanceof CarbonInterface && $expiresAt->isPast();

        $needsReauth = false;
        if ($expiresAt === null) {
            $tokenStatus = 'Unknown (masa berlaku token tidak tercatat)';
        } elseif (! $isExpired) {
            $tokenStatus = 'Aktif hingga '.$expiresAt->timezone(config('app.timezone'))->format('d M Y H:i');
        } elseif ($hasRefreshToken) {
            $tokenStatus = 'Access token kadaluarsa — refresh token tersedia (otomatis diperbarui saat sync)';
        } else {
            $tokenStatus = 'Token kadaluarsa tanpa refresh token — perlu autentikasi ulang';
            $needsReauth = true;
        }

        $friendlyError = null;
        if ($latestRun !== null && $latestRun->status === SyncStatus::Failed) {
            $rawError = (string) ($latestRun->error_message ?: $latestRun->error_code ?: '');
            if ($this->looksLikeAuthError($rawError)) {
                $needsReauth = true;
                $friendlyError = 'Sesi autentikasi Google telah berakhir atau izin dicabut. Hubungkan ulang akun Google Search Console.';
            } else {
                $friendlyError = $this->sanitizeErrorMessage($rawError)
                    ?: 'Sinkronisasi Google Search Console terakhir gagal. Coba uji koneksi atau jalankan ulang sinkronisasi.';
            }
        } elseif ($needsReauth) {
            $friendlyError = 'Token akses Google sudah kadaluarsa dan tidak memiliki refresh token. Diperlukan autentikasi ulang.';
        }

        if ($needsReauth) {
            $status = 'Error';
            $summary = 'Perlu autentikasi ulang Google OAuth';
        } elseif ($latestRun !== null && in_array($latestRun->status, [SyncStatus::Queued, SyncStatus::Running], true)) {
            $status = 'Checking';
            $summary = 'Sinkronisasi Google Search Console sedang berjalan';
        } elseif ($latestRun !== null && $latestRun->status === SyncStatus::Failed) {
            $status = 'Error';
            $summary = 'Sinkronisasi GSC terakhir mengalami kegagalan';
        } elseif (blank($connection->property_url)) {
            $status = 'Warning';
            $summary = 'Terhubung, tetapi properti Search Console belum dipilih';
        } elseif ($latestRun === null) {
            $status = 'Warning';
            $summary = 'Terhubung, belum pernah menjalankan sinkronisasi data';
        } elseif ($latestRun->status === SyncStatus::Partial) {
            $status = 'Warning';
            $summary = 'Terhubung, hasil sinkronisasi terakhir bersifat parsial';
        } else {
            $status = 'Connected';
            $summary = 'Terhubung dan data sinkronisasi terakhir berhasil';
        }

        $badge = $this->statusPresentation($status);

        return [
            'status' => $status,
            'variant' => $badge['variant'],
            'dot' => $badge['dot'],
            'is_connected' => true,
            'oauth_configured' => $oauthConfigured,
            'auth_status' => $needsReauth
                ? 'Perlu Autentikasi Ulang (OAuth 2.0)'
                : 'Terautentikasi (OAuth 2.0 Read-Only)',
            'token_status' => $tokenStatus,
            'needs_reauth' => $needsReauth,
            'property_url' => $connection->property_url,
            'connected_at' => $connection->connected_at,
            'last_sync_at' => $latestRun?->completed_at ?? $latestRun?->started_at ?? $latestRun?->created_at,
            'last_sync_status' => $latestRun?->status?->label(),
            'rows_received' => $latestRun?->rows_received,
            'friendly_error' => $friendlyError,
            'summary' => $summary,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function checkWordPress(): array
    {
        $allowedHostsSetting = ApplicationSetting::query()
            ->where('key', 'allowed_hosts')
            ->first();

        $allowedHosts = $allowedHostsSetting !== null
            ? (array) $allowedHostsSetting->typedValue()
            : (array) config('seo.allowed_hosts', []);

        $allowedHosts = array_values(array_filter(array_map(
            static fn (mixed $host): string => strtolower(trim((string) $host)),
            $allowedHosts
        )));

        $sitemapSetting = ApplicationSetting::query()
            ->where('key', 'sitemap_url')
            ->first();
        $sitemapUrl = trim((string) ($sitemapSetting?->typedValue() ?: config('seo.sitemap_url', '')));

        $restAuthConfigured = filled(config('seo.wordpress.rest_username'))
            && filled(config('seo.wordpress.rest_app_password'));

        $activeArticles = Article::query()->where('is_active', true)->count();
        $yoastSynced = Article::query()
            ->where('is_active', true)
            ->where('focus_keyword_source', 'yoast')
            ->count();
        $syncedWithoutYoast = Article::query()
            ->where('is_active', true)
            ->whereNotNull('focus_keyword_synced_at')
            ->whereNull('yoast_focus_keyword')
            ->count();

        $lastYoastSyncRaw = Article::query()
            ->whereNotNull('focus_keyword_synced_at')
            ->max('focus_keyword_synced_at');
        $lastYoastSyncAt = filled($lastYoastSyncRaw) ? Carbon::parse((string) $lastYoastSyncRaw) : null;

        if ($allowedHosts === []) {
            $status = 'Disconnected';
            $summary = 'Domain allowlist WordPress belum dikonfigurasi';
        } elseif ($lastYoastSyncAt !== null && $yoastSynced > 0) {
            $status = 'Connected';
            $summary = "Terhubung — {$yoastSynced} artikel memiliki Focus Keyword Yoast";
        } elseif ($lastYoastSyncAt !== null && $syncedWithoutYoast > 0 && $yoastSynced === 0) {
            $status = 'Warning';
            $summary = 'Sinkronisasi Yoast terakhir tidak menemukan Focus Keyword — periksa WordPress REST API';
        } elseif ($activeArticles > 0) {
            $status = 'Connected';
            $summary = "{$activeArticles} artikel terdaftar (belum ada sinkronisasi Yoast terakhir)";
        } else {
            $status = 'Unknown';
            $summary = 'Domain dikonfigurasi, belum ada pengecekan atau impor artikel WordPress';
        }

        $badge = $this->statusPresentation($status);

        return [
            'status' => $status,
            'variant' => $badge['variant'],
            'dot' => $badge['dot'],
            'allowed_hosts' => $allowedHosts,
            'sitemap_url' => $sitemapUrl !== '' ? $sitemapUrl : null,
            'rest_auth_configured' => $restAuthConfigured,
            'articles_count' => $activeArticles,
            'yoast_synced_count' => $yoastSynced,
            'yoast_unavailable_count' => $syncedWithoutYoast,
            'last_yoast_sync_at' => $lastYoastSyncAt,
            'summary' => $summary,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function checkQueue(): array
    {
        $driver = (string) config('queue.default', 'database');
        $pendingJobs = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;
        $failedJobs = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;

        $oldestPendingTimestamp = Schema::hasTable('jobs')
            ? DB::table('jobs')->min('created_at')
            : null;
        $oldestPendingMinutes = $oldestPendingTimestamp !== null
            ? max(0, (int) floor((time() - (int) $oldestPendingTimestamp) / 60))
            : null;

        $runningAudits = Audit::query()
            ->whereIn('status', [AuditStatus::Queued->value, AuditStatus::Running->value])
            ->count();
        $runningSyncs = GscSyncRun::query()
            ->whereIn('status', [SyncStatus::Queued->value, SyncStatus::Running->value])
            ->count();
        $activeWorkCount = $pendingJobs + $runningAudits + $runningSyncs;

        if ($oldestPendingMinutes !== null && $oldestPendingMinutes >= 10) {
            $status = 'Error';
            $summary = "{$pendingJobs} pekerjaan antrean tertahan > {$oldestPendingMinutes} menit — periksa queue worker";
        } elseif ($failedJobs > 0) {
            $status = 'Warning';
            $summary = "{$failedJobs} pekerjaan tercatat gagal pada antrean";
        } elseif ($activeWorkCount > 0) {
            $status = 'Checking';
            $summary = "{$activeWorkCount} proses latar belakang sedang berjalan / menunggu antrean";
        } else {
            $status = 'Connected';
            $summary = 'Antrean normal, tidak ada pekerjaan tertahan';
        }

        $badge = $this->statusPresentation($status);

        return [
            'status' => $status,
            'variant' => $badge['variant'],
            'dot' => $badge['dot'],
            'driver' => $driver,
            'pending_jobs' => $pendingJobs,
            'failed_jobs' => $failedJobs,
            'oldest_pending_minutes' => $oldestPendingMinutes,
            'running_audits' => $runningAudits,
            'running_syncs' => $runningSyncs,
            'summary' => $summary,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function checkSyncAndAudit(): array
    {
        $articlesCount = Article::query()->where('is_active', true)->count();
        $openStatuses = [IssueStatus::Open->value, IssueStatus::InProgress->value];
        $openIssuesCount = SeoIssue::query()->whereIn('status', $openStatuses)->count();
        $criticalHighCount = SeoIssue::query()
            ->whereIn('status', $openStatuses)
            ->whereIn('severity', [IssueSeverity::Critical->value, IssueSeverity::High->value])
            ->count();

        $runningAuditsCount = Audit::query()
            ->whereIn('status', [AuditStatus::Queued->value, AuditStatus::Running->value])
            ->count();

        $latestAudit = Audit::query()
            ->with('article:id,title,normalized_url')
            ->latest('id')
            ->first();

        $latestGscSync = GscSyncRun::query()
            ->latest('id')
            ->first();

        if ($runningAuditsCount > 0 || ($latestGscSync && in_array($latestGscSync->status, [SyncStatus::Queued, SyncStatus::Running], true))) {
            $status = 'Checking';
            $summary = 'Proses audit SEO atau sinkronisasi data sedang berjalan';
        } elseif (($latestAudit && $latestAudit->status === AuditStatus::Failed) || ($latestGscSync && $latestGscSync->status === SyncStatus::Failed)) {
            $status = 'Warning';
            $summary = 'Terdapat proses audit atau sinkronisasi terakhir yang gagal';
        } elseif ($latestAudit !== null || $latestGscSync !== null) {
            $status = 'Connected';
            $summary = 'Audit SEO dan sinkronisasi data berjalan normal';
        } else {
            $status = 'Unknown';
            $summary = 'Belum ada riwayat audit SEO atau sinkronisasi data';
        }

        $badge = $this->statusPresentation($status);

        return [
            'status' => $status,
            'variant' => $badge['variant'],
            'dot' => $badge['dot'],
            'articles_count' => $articlesCount,
            'open_issues_count' => $openIssuesCount,
            'critical_high_issues_count' => $criticalHighCount,
            'running_audits_count' => $runningAuditsCount,
            'latest_audit' => $latestAudit,
            'latest_gsc_sync' => $latestGscSync,
            'summary' => $summary,
        ];
    }

    /**
     * @param  list<string>  $statuses
     * @return array{status: string, variant: string, dot: string, summary: string}
     */
    private function resolveOverallStatus(array $statuses): array
    {
        if (in_array('Error', $statuses, true)) {
            $status = 'Error';
            $summary = 'Ada gangguan pada layanan atau integrasi yang perlu segera ditangani.';
        } elseif (in_array('Warning', $statuses, true)) {
            $status = 'Warning';
            $summary = 'Aplikasi aktif, namun ada konfigurasi atau integrasi yang perlu perhatian.';
        } elseif (in_array('Checking', $statuses, true)) {
            $status = 'Checking';
            $summary = 'Aplikasi aktif dan sedang memproses sinkronisasi atau audit latar belakang.';
        } elseif (in_array('Disconnected', $statuses, true)) {
            $status = 'Warning';
            $summary = 'Aplikasi berjalan normal, sebagian integrasi eksternal belum dihubungkan.';
        } else {
            $status = 'Connected';
            $summary = 'Seluruh layanan inti dan integrasi aktif dalam kondisi baik.';
        }

        $badge = $this->statusPresentation($status);

        return [
            'status' => $status,
            'variant' => $badge['variant'],
            'dot' => $badge['dot'],
            'summary' => $summary,
        ];
    }

    /**
     * @return array{variant: string, dot: string}
     */
    private function statusPresentation(string $status): array
    {
        return match ($status) {
            'Connected' => ['variant' => 'pass', 'dot' => 'pass'],
            'Warning' => ['variant' => 'warning', 'dot' => 'warning'],
            'Error' => ['variant' => 'fail', 'dot' => 'fail'],
            'Checking' => ['variant' => 'info', 'dot' => 'info'],
            default => ['variant' => 'neutral', 'dot' => 'neutral'],
        };
    }

    private function looksLikeAuthError(string $message): bool
    {
        $lower = strtolower($message);

        return str_contains($lower, 'invalid_grant')
            || str_contains($lower, 'unauthorized')
            || str_contains($lower, '401')
            || str_contains($lower, 'token')
            || str_contains($lower, 're-auth')
            || str_contains($lower, 'oauth');
    }

    private function sanitizeErrorMessage(string $message): string
    {
        $clean = trim($message);
        if ($clean === '') {
            return '';
        }

        $redacted = (string) preg_replace(
            '/(GOCSPX-[A-Za-z0-9_\-]+|ya29\.[A-Za-z0-9_\-\.]+|Bearer\s+\S+|Basic\s+\S+)/i',
            '[REDACTED]',
            $clean
        );

        return Str::limit($redacted, 220);
    }
}
