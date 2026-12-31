<?php

namespace App\Http\Controllers;

use App\Models\EmailDeliveryLog;
use App\Models\GscConnection;
use App\Models\Website;
use App\Services\ActivityLogger;
use App\Services\Discovery\FreeDiscoveryConfigService;
use App\Services\Discovery\FreeSearchDiscoveryManager;
use App\Services\Email\EmailProviderConfigService;
use App\Services\Email\TransactionalEmailService;
use App\Services\Google\OAuth\GoogleIntegrationConfigService;
use App\Services\Serp\SerpProviderConfigService;
use App\Services\Serp\SerpProviderRegistry;
use App\Services\Serp\SerpSnapshotService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Master Admin Integration Control Plane: Google OAuth, SERP Providers & Transactional Email.
 */
class MasterAdminIntegrationController extends Controller
{
    public function __construct(
        private readonly EmailProviderConfigService $emailConfig,
        private readonly TransactionalEmailService $mailer,
        private readonly GoogleIntegrationConfigService $googleIntegrationConfig,
        private readonly SerpProviderConfigService $serpConfig,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function googleIntegration(): View
    {
        return view('master-admin.google-integration', [
            'summary' => $this->googleIntegrationConfig->statusSummary(),
            'stats' => [
                'active_accounts' => GscConnection::query()->whereNull('disconnected_at')->where('auth_mode', 'oauth')->count(),
                'connected_websites' => Website::query()->where('gsc_connection_status', 'connected')->count(),
                'error_connections' => Website::query()->whereIn('gsc_connection_status', ['token_expired', 'access_revoked', 'permission_insufficient', 'sync_error', 'google_api_unavailable', 'error'])->count(),
            ],
        ]);
    }

    public function updateGoogleIntegration(Request $request): RedirectResponse
    {
        $existingClientId = $this->googleIntegrationConfig->clientId();

        $validated = $request->validate([
            'client_id' => [$existingClientId === '' ? 'required' : 'nullable', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:255'],
            'redirect_uri' => ['required', 'url', 'max:500'],
        ]);

        $clientId = filled($validated['client_id'] ?? null) ? trim((string) $validated['client_id']) : $existingClientId;

        $this->googleIntegrationConfig->savePlatformConfig(
            clientId: $clientId,
            clientSecret: $validated['client_secret'] ?? null,
            redirectUri: trim((string) $validated['redirect_uri']),
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('master-admin.google-integration.index')
            ->with('status', 'Konfigurasi Google OAuth platform berhasil diperbarui.');
    }

    public function serpProvider(): View
    {
        return view('master-admin.serp-provider', [
            'summary' => $this->serpConfig->summary(),
            'providers' => $this->serpConfig->all(),
            'adapters' => app(SerpProviderRegistry::class)->all(),
            'freeDiscovery' => app(FreeDiscoveryConfigService::class)->summary(),
            'freeDiscoveryStatuses' => app(FreeSearchDiscoveryManager::class)->providerStatuses(),
        ]);
    }

    public function updateSerpProvider(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'provider' => ['required', Rule::in(['none', 'serper'])],
            'enabled' => ['nullable', 'boolean'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'monthly_limit' => ['required', 'integer', 'min:0', 'max:1000000'],
            'results_limit' => ['required', 'integer', 'min:10', 'max:30'],
            'cost_per_request_usd' => ['required', 'numeric', 'min:0', 'max:1'],
        ]);

        $provider = (string) $validated['provider'];
        $enabled = $request->boolean('enabled') && $provider !== 'none';

        if ($enabled && blank($validated['api_key'] ?? null) && $this->serpConfig->apiKey() === '') {
            return back()->withInput()->with('error', 'Masukkan API Key resmi terlebih dahulu sebelum mengaktifkan SERP Provider.');
        }

        $this->serpConfig->saveConfig(
            provider: $provider,
            enabled: $enabled,
            apiKey: $validated['api_key'] ?? null,
            monthlyLimit: (int) $validated['monthly_limit'],
            resultsLimit: (int) $validated['results_limit'],
            costPerRequestUsd: (float) $validated['cost_per_request_usd'],
            actor: $request->user(),
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('master-admin.serp-provider.index')
            ->with('status', 'Konfigurasi SERP Provider berhasil diperbarui.');
    }

    public function testSerpProvider(Request $request, SerpSnapshotService $snapshotService): RedirectResponse
    {
        $result = $snapshotService->testActiveProviderConnection();

        $this->activityLogger->log(
            action: 'master_admin.serp_provider.tested',
            actor: $request->user(),
            metadata: [
                'provider' => $result['provider'],
                'ok' => $result['ok'],
                'results_count' => $result['results_count'],
            ],
            ipAddress: $request->ip(),
            isPlatformEvent: true,
        );

        return redirect()
            ->route('master-admin.serp-provider.index')
            ->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    public function emailProvider(): View
    {
        $config = $this->emailConfig->publicConfig();

        return view('master-admin.email-provider', [
            'config' => $config,
            'dnsStatus' => $this->emailConfig->inspectSenderDns($config['sender_domain']),
            'externalReady' => $this->emailConfig->isExternalProviderReady(),
            'stats' => [
                'sent_to_provider' => EmailDeliveryLog::query()->whereIn('status', ['sent_to_provider', 'sent', 'accepted', 'delivered'])->count(),
                'log_only' => EmailDeliveryLog::query()->where('status', 'log_only')->count(),
                'failed' => EmailDeliveryLog::query()->whereIn('status', ['failed', 'bounced', 'rejected'])->count(),
            ],
            'logs' => EmailDeliveryLog::query()
                ->with(['user:id,name,email', 'company:id,name'])
                ->latest('id')
                ->paginate(20),
        ]);
    }

    public function updateEmailProvider(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'provider' => ['required', Rule::in(EmailProviderConfigService::VALID_PROVIDERS)],
            'host' => ['nullable', 'string', 'max:255'],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'username' => ['nullable', 'string', 'max:255'],
            'secret' => ['nullable', 'string', 'max:512'],
            'encryption' => ['nullable', Rule::in(['tls', 'ssl', 'none'])],
            'from_name' => ['required', 'string', 'max:120'],
            'from_address' => ['required', 'email', 'max:255'],
            'is_enabled' => ['nullable', 'boolean'],
        ]);

        $this->emailConfig->update($validated, $request->user(), $request->ip());

        return back()->with('status', 'Konfigurasi Email Provider berhasil disimpan secara aman (kredensial terenkripsi).');
    }

    public function testEmailConnection(): RedirectResponse
    {
        $result = $this->emailConfig->testConnection();

        return back()->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    public function sendTestEmail(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'test_email' => ['required', 'email', 'max:255'],
        ]);

        $delivery = $this->mailer->send(
            recipientEmail: (string) $validated['test_email'],
            subject: 'Test Pengiriman Email Transactional — SEO TRACKER',
            templateKey: 'test_email',
            templateData: [
                'heading' => 'Konfirmasi Pengiriman Email SEO TRACKER',
                'intro' => 'Email ini dikirim dari panel Master Admin SEO TRACKER untuk memverifikasi koneksi transactional email provider Anda.',
                'security_note' => 'Waktu pengiriman: '.now()->timezone((string) config('app.timezone', 'Asia/Jakarta'))->format('d M Y H:i:s').' WIB.',
            ],
            user: $request->user(),
        );

        if ($delivery->status === TransactionalEmailService::STATUS_SENT_TO_PROVIDER) {
            $msgId = $delivery->provider_message_id ? " (Message ID: {$delivery->provider_message_id})" : '';

            return back()->with(
                'status',
                'Email diterima oleh mail provider ('.strtoupper($delivery->provider).") untuk diproses ke {$validated['test_email']}{$msgId}. Catatan: status ini menandakan provider menerima pesan — periksa inbox/spam Gmail penerima dan pastikan SPF/DKIM/DMARC domain pengirim valid."
            );
        }

        if ($delivery->status === TransactionalEmailService::STATUS_LOG_ONLY) {
            return back()->with('error', $delivery->error_message ?: 'Provider masih dalam mode LOG (tidak mengirim ke Gmail).');
        }

        return back()->with('error', 'Pengiriman test email gagal: '.($delivery->error_message ?: 'Periksa konfigurasi provider.'));
    }
}
