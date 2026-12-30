<?php

namespace App\Http\Controllers;

use App\Enums\CompanyVerificationStatus;
use App\Enums\WebsitePlatform;
use App\Enums\WebsiteVerificationMethod;
use App\Enums\WebsiteVerificationStatus;
use App\Models\GscConnection;
use App\Models\GscSyncRun;
use App\Models\Website;
use App\Models\WizardDraft;
use App\Services\ActivityLogger;
use App\Services\Articles\DomainAllowlistService;
use App\Services\Articles\UrlNormalizer;
use App\Services\Google\OAuth\GoogleIntegrationConfigService;
use App\Services\Google\OAuth\GoogleServiceAccountService;
use App\Services\Google\OAuth\GscConnectionService;
use App\Services\Google\OAuth\GscConnectionStatusService;
use App\Services\Google\SearchConsole\GscApiException;
use App\Services\Google\SearchConsole\GscCsvImportService;
use App\Services\Google\SearchConsole\GscPropertyMatcher;
use App\Services\Google\SearchConsole\GscSitesClient;
use App\Services\Identity\CompanyIdentityProtectionService;
use App\Services\Platforms\WebsiteConnectorFactory;
use App\Services\Queue\JobProgressTracker;
use App\Services\Subscriptions\CompanyEntitlementService;
use App\Services\Tenancy\TenantContextService;
use App\Services\Websites\WebsiteAccessService;
use App\Services\Websites\WebsiteVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class WebsiteConnectionController extends Controller
{
    public function __construct(
        private readonly WebsiteAccessService $accessService,
        private readonly WebsiteVerificationService $verificationService,
        private readonly GoogleServiceAccountService $serviceAccountService,
        private readonly GoogleIntegrationConfigService $googleIntegrationConfig,
        private readonly GscConnectionService $gscConnectionService,
        private readonly GscConnectionStatusService $gscStatusService,
        private readonly GscSitesClient $gscSitesClient,
        private readonly GscPropertyMatcher $gscPropertyMatcher,
        private readonly GscCsvImportService $csvImportService,
        private readonly WebsiteConnectorFactory $connectorFactory,
        private readonly JobProgressTracker $jobTracker,
        private readonly UrlNormalizer $urlNormalizer,
        private readonly DomainAllowlistService $allowlistService,
        private readonly ActivityLogger $activityLogger,
        private readonly TenantContextService $tenantContext,
        private readonly CompanyEntitlementService $companyEntitlements,
        private readonly CompanyIdentityProtectionService $identityProtection,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $websites = Website::query()
            ->accessibleBy($user)
            ->withCount(['articles as active_articles_count' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('name')
            ->get();

        $activeWebsite = $this->accessService->resolveSelectedWebsite($request);
        $activeGscConnection = GscConnection::query()
            ->whereNull('disconnected_at')
            ->latest('connected_at')
            ->first();

        return view('websites.index', [
            'websites' => $websites,
            'activeWebsite' => $activeWebsite,
            'activeGscConnection' => $activeGscConnection,
            'platforms' => WebsitePlatform::cases(),
            'canManage' => $this->accessService->canManage($user),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($this->accessService->canManage($request->user()), 403);

        $draftKey = 'website_create';
        $draft = WizardDraft::forUser($request->user(), $draftKey);

        return view('websites.create', [
            'platforms' => WebsitePlatform::cases(),
            'draftKey' => $draftKey,
            'draft' => $draft,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->accessService->canManage($request->user()), 403);

        $activeCompany = $this->tenantContext->resolveActiveCompany($request->user(), $request);
        if ($activeCompany !== null) {
            $limitCheck = $this->companyEntitlements->checkLimit($activeCompany, 'max_websites', $activeCompany->websites()->count());
            if (! $limitCheck['allowed']) {
                return back()->withInput()->with('error', $limitCheck['reason'] ?? 'Batas website paket perusahaan Anda telah tercapai.');
            }
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'base_url' => ['required', 'string', 'max:255'],
            'platform' => ['required', Rule::in(WebsitePlatform::values())],
            'gsc_property_type' => ['nullable', Rule::in(['url_prefix', 'domain'])],
            'seo_plugin' => ['nullable', Rule::in(['none', 'yoast', 'rank_math', 'other'])],
            'description' => ['nullable', 'string', 'max:1000'],
            'sitemap_url' => ['nullable', 'url', 'max:255'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        $rawUrl = trim((string) $validated['base_url']);
        if (! preg_match('#^https?://#i', $rawUrl)) {
            $rawUrl = 'https://'.$rawUrl;
        }

        try {
            $normalized = $this->urlNormalizer->normalize($rawUrl);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['base_url' => 'URL atau domain website tidak valid: '.$e->getMessage()]);
        }

        $domain = strtolower((string) parse_url($normalized, PHP_URL_HOST));
        $sanitizedHosts = $this->allowlistService->sanitizeHostList([$domain]);
        if ($sanitizedHosts === []) {
            return back()->withInput()->withErrors(['base_url' => 'Domain tidak valid atau diblokir (localhost / alamat IP internal tidak diizinkan).']);
        }

        $domain = $sanitizedHosts[0];
        $domainConflict = $this->identityProtection->checkDomainConflict($domain, $activeCompany);
        if ($domainConflict['status'] !== 'available') {
            return back()
                ->withInput()
                ->with('domain_conflict_domain', $domainConflict['status'] === 'claimed_by_another_tenant' ? $domain : null)
                ->withErrors(['base_url' => (string) $domainConflict['message']]);
        }

        $scheme = strtolower((string) (parse_url($normalized, PHP_URL_SCHEME) ?: 'https'));
        $baseUrl = "{$scheme}://{$domain}";
        $propertyType = (string) ($validated['gsc_property_type'] ?? 'url_prefix');
        $defaultMethod = $propertyType === 'domain'
            ? WebsiteVerificationMethod::DnsTxt
            : WebsiteVerificationMethod::MetaTag;

        $website = Website::query()->create([
            'company_id' => $activeCompany?->id,
            'name' => trim((string) $validated['name']),
            'domain' => $domain,
            'base_url' => $baseUrl,
            'platform' => WebsitePlatform::from((string) $validated['platform']),
            'gsc_property_type' => $propertyType,
            'seo_plugin' => (string) ($validated['seo_plugin'] ?? 'none'),
            'description' => $validated['description'] ?? null,
            'sitemap_url' => $validated['sitemap_url'] ?? null,
            'status' => (string) ($validated['status'] ?? 'active'),
            'verification_method' => $defaultMethod,
            'verification_status' => WebsiteVerificationStatus::Unverified,
            'gsc_connection_status' => 'disconnected',
            'created_by' => $request->user()->id,
        ]);

        $website->users()->syncWithoutDetaching([$request->user()->id => ['access_role' => 'owner']]);

        WizardDraft::clearFor($request->user(), 'website_create');

        $this->activityLogger->log(
            action: 'website.created',
            actor: $request->user(),
            subject: $website,
            metadata: [
                'domain' => $domain,
                'platform' => $website->platform->value,
                'gsc_property_type' => $propertyType,
            ],
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('websites.show', ['website' => $website, 'step' => 2])
            ->with('status', "Website {$website->name} ({$website->domain}) berhasil ditambahkan. Lanjutkan Langkah 2 untuk verifikasi kepemilikan.");
    }

    public function show(Request $request, Website $website): View
    {
        abort_unless($this->accessService->canAccess($request->user(), $website), 403);

        $website->loadMissing('company', 'gscConnection');
        $gscStatus = $this->gscStatusService->resolveForWebsite($website);
        $workspaceGoogleAccounts = $this->gscConnectionService->workspaceOAuthConnections($website->company);

        $activeMethod = $website->verification_method ?? ($website->isDomainProperty()
            ? WebsiteVerificationMethod::DnsTxt
            : WebsiteVerificationMethod::MetaTag);

        if ($activeMethod === WebsiteVerificationMethod::Gsc) {
            $activeMethod = $website->isDomainProperty()
                ? WebsiteVerificationMethod::DnsTxt
                : WebsiteVerificationMethod::MetaTag;
        }

        // Map unified numeric steps (1..4) AND legacy named steps ('verify', 'gsc', 'analyze', 'settings') seamlessly
        $requestedView = $request->string('view')->toString();
        $requestedStep = $request->string('step')->toString();

        $stepAliases = [
            '1' => '1',
            'info' => '1',
            '2' => '2',
            'verify' => '2',
            '3' => '3',
            'gsc' => '3',
            '4' => '4',
            'analyze' => '4',
            'settings' => 'settings',
        ];

        $setupCompleted = is_array($website->crawl_settings) && ! empty($website->crawl_settings['setup_completed_at']);

        if ($requestedView === 'overview') {
            $activeStep = 'overview';
        } elseif (isset($stepAliases[$requestedStep])) {
            $activeStep = $stepAliases[$requestedStep];
        } elseif ($request->session()->has('gsc_csv_preview_'.$website->id) || $request->filled('connection_id')) {
            $activeStep = '3';
        } elseif ($setupCompleted) {
            $activeStep = 'overview';
        } elseif (! in_array($website->verification_status->value, ['tag_detected', 'verified'], true)) {
            $activeStep = '2';
        } elseif (! $gscStatus['connected'] && $website->gsc_connection_status !== 'manual_csv') {
            $activeStep = '3';
        } else {
            $activeStep = '4';
        }

        // Inline Step 3 Google Search Console property discovery (no second wizard needed!)
        $selectedConnectionId = (int) $request->query('connection_id', $website->gsc_connection_id ?? 0);
        $selectedConnection = $workspaceGoogleAccounts->firstWhere('id', $selectedConnectionId)
            ?? ($request->filled('connection_id') ? null : $workspaceGoogleAccounts->first());

        $matchedProperties = ['matching' => [], 'other' => [], 'recommended_url' => null];
        $propertiesError = null;

        if ($activeStep === '3' && $selectedConnection !== null && (! $gscStatus['connected'] || $request->boolean('choose_property') || $request->filled('connection_id'))) {
            try {
                $rawProperties = $this->gscSitesClient->listProperties($selectedConnection);
                $matchedProperties = $this->gscPropertyMatcher->matchForWebsite($website, $rawProperties);
            } catch (GscApiException $exception) {
                $propertiesError = $exception->getMessage();
            }
        }

        $latestGscSyncRun = GscSyncRun::query()
            ->where(function ($q) use ($website): void {
                $q->where('website_id', $website->id);
                if (filled($website->gsc_property_url)) {
                    $q->orWhere('property_url', $website->gsc_property_url);
                }
            })
            ->latest('id')
            ->first();

        $planMaxUrls = 500;
        if ($website->company !== null) {
            $crawlLimit = $this->companyEntitlements->effectiveLimit($website->company, 'max_crawls_per_month');
            if (is_int($crawlLimit) && $crawlLimit > 0) {
                $planMaxUrls = $crawlLimit;
            }
        }

        return view('websites.show', [
            'website' => $website->loadCount(['articles as active_articles_count' => fn ($q) => $q->where('is_active', true)]),
            'wizardMethods' => WebsiteVerificationMethod::wizardCases(),
            'activeMethod' => $activeMethod,
            'activeStep' => $activeStep,
            'platforms' => WebsitePlatform::cases(),
            'gscStatus' => $gscStatus,
            'workspaceGoogleAccounts' => $workspaceGoogleAccounts,
            'selectedConnection' => $selectedConnection,
            'matchedProperties' => $matchedProperties,
            'propertiesError' => $propertiesError,
            'verifyResult' => $request->session()->get('gsc_wizard_verify_result'),
            'oauthReady' => $this->googleIntegrationConfig->isReady(),
            'latestGscSyncRun' => $latestGscSyncRun,
            'planMaxUrls' => $planMaxUrls,
            'csvPreview' => $request->session()->get('gsc_csv_preview_'.$website->id),
            'canManage' => $this->accessService->canManage($request->user(), $website),
        ]);
    }

    /**
     * Step 4 Finish Setup & Start Analysis: save crawl settings, trigger site sync + GSC sync if connected.
     */
    public function finishSetup(Request $request, Website $website): RedirectResponse
    {
        abort_unless($this->accessService->canManage($request->user(), $website), 403);

        $validated = $request->validate([
            'crawl_scope' => ['required', Rule::in(['all_pages', 'articles_only', 'sitemap_only'])],
            'max_urls' => ['required', 'integer', 'min:10', 'max:10000'],
            'sitemap_url' => ['nullable', 'url', 'max:255'],
            'include_paths' => ['nullable', 'string', 'max:500'],
            'exclude_paths' => ['nullable', 'string', 'max:500'],
        ]);

        $maxUrls = (int) $validated['max_urls'];
        if ($website->company !== null) {
            $crawlLimit = $this->companyEntitlements->effectiveLimit($website->company, 'max_crawls_per_month');
            if (is_int($crawlLimit) && $crawlLimit > 0) {
                $maxUrls = min($maxUrls, $crawlLimit);
            }
        }

        $website->update([
            'sitemap_url' => filled($validated['sitemap_url'] ?? null) ? trim((string) $validated['sitemap_url']) : $website->sitemap_url,
            'crawl_settings' => [
                'scope' => (string) $validated['crawl_scope'],
                'max_urls' => $maxUrls,
                'include_paths' => trim((string) ($validated['include_paths'] ?? '')),
                'exclude_paths' => trim((string) ($validated['exclude_paths'] ?? '')),
                'setup_completed_at' => now()->toIso8601String(),
            ],
        ]);

        $this->activityLogger->log(
            action: 'website.setup_finished',
            actor: $request->user(),
            subject: $website,
            metadata: [
                'crawl_scope' => $validated['crawl_scope'],
                'max_urls' => $maxUrls,
                'gsc_connected' => $website->isGscConnected(),
            ],
            ipAddress: $request->ip(),
            companyId: $website->company_id,
        );

        // Dispatch GSC sync automatically if website is verified & connected to Google Search Console
        if ($website->isGscConnected()) {
            $this->gscConnectionService->triggerWebsiteSync($website->fresh(), $request->user(), $request->ip(), runSync: false);
        }

        return redirect()
            ->route('websites.show', ['website' => $website, 'view' => 'overview'])
            ->with('status', "Setup {$website->name} selesai! Konfigurasi crawling telah disimpan".($website->isGscConnected() ? ' dan sinkronisasi Google Search Console telah dijadwalkan.' : '. Anda dapat menghubungkan Google Search Console kapan saja.'));
    }

    public function update(Request $request, Website $website): RedirectResponse
    {
        abort_unless($this->accessService->canManage($request->user(), $website), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'platform' => ['required', Rule::in(WebsitePlatform::values())],
            'gsc_property_type' => ['nullable', Rule::in(['url_prefix', 'domain'])],
            'seo_plugin' => ['nullable', Rule::in(['none', 'yoast', 'rank_math', 'other'])],
            'description' => ['nullable', 'string', 'max:1000'],
            'sitemap_url' => ['nullable', 'url', 'max:255'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $website->update([
            'name' => trim((string) $validated['name']),
            'platform' => WebsitePlatform::from((string) $validated['platform']),
            'gsc_property_type' => (string) ($validated['gsc_property_type'] ?? $website->gsc_property_type ?? 'url_prefix'),
            'seo_plugin' => (string) ($validated['seo_plugin'] ?? 'none'),
            'description' => $validated['description'] ?? null,
            'sitemap_url' => $validated['sitemap_url'] ?? null,
            'status' => (string) $validated['status'],
        ]);

        $this->activityLogger->log(
            action: 'website.updated',
            actor: $request->user(),
            subject: $website,
            metadata: ['platform' => $website->platform->value, 'status' => $website->status],
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('websites.show', $website)
            ->with('status', 'Informasi website berhasil diperbarui.');
    }

    public function saveVerificationCode(Request $request, Website $website): RedirectResponse
    {
        abort_unless($this->accessService->canManage($request->user(), $website), 403);

        $validated = $request->validate([
            'method' => ['required', Rule::in(WebsiteVerificationMethod::values())],
            'verification_code' => ['nullable', 'string', 'max:500'],
            'verification_filename' => ['nullable', 'string', 'max:255'],
        ]);

        $method = WebsiteVerificationMethod::from((string) $validated['method']);
        $saved = $this->verificationService->saveVerificationInput(
            website: $website,
            method: $method,
            tokenInput: $validated['verification_code'] ?? null,
            filenameInput: $validated['verification_filename'] ?? null,
        );

        // Security: never log the raw verification token.
        $this->activityLogger->log(
            action: 'website.verification_code_updated',
            actor: $request->user(),
            subject: $website,
            metadata: ['method' => $method->value, 'saved' => $saved['ok']],
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('websites.show', $website)
            ->with($saved['ok'] ? 'status' : 'error', $saved['message']);
    }

    public function downloadVerificationFile(Request $request, Website $website): Response
    {
        abort_unless($this->accessService->canAccess($request->user(), $website), 403);

        $filename = $this->verificationService->normalizeGoogleVerificationFilename($website->google_verification_filename);
        abort_if($filename === null, 404, 'Nama file verifikasi Google belum disimpan.');

        $content = $this->verificationService->buildGoogleHtmlFileContent($filename);

        return response($content, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function verify(Request $request, Website $website): RedirectResponse
    {
        abort_unless($this->accessService->canManage($request->user(), $website), 403);

        $validated = $request->validate([
            'method' => ['required', Rule::in(WebsiteVerificationMethod::values())],
            'verification_code' => ['nullable', 'string', 'max:500'],
            'verification_filename' => ['nullable', 'string', 'max:255'],
        ]);

        $method = WebsiteVerificationMethod::from((string) $validated['method']);

        // Allow one-step paste + check when verification code or filename is provided
        if (filled($validated['verification_code'] ?? null) || filled($validated['verification_filename'] ?? null)) {
            $saved = $this->verificationService->saveVerificationInput(
                website: $website,
                method: $method,
                tokenInput: $validated['verification_code'] ?? null,
                filenameInput: $validated['verification_filename'] ?? null,
            );

            if (! $saved['ok']) {
                return redirect()
                    ->route('websites.show', $website)
                    ->with('error', $saved['message']);
            }
            $website->refresh();
        }

        $result = $this->verificationService->verify($website, $method);

        // Technical domain control proves WebsiteVerified only — NEVER auto-grants legal CompanyVerified!
        if (($result['verified'] || $result['detected']) && $website->company !== null) {
            $currentCompanyStatus = $website->company->effectiveVerificationStatus();
            if (in_array($currentCompanyStatus, [CompanyVerificationStatus::Unverified, CompanyVerificationStatus::EmailVerified], true)) {
                $website->company->update(['verification_status' => CompanyVerificationStatus::WebsiteVerified]);
            }
        }

        $this->activityLogger->log(
            action: 'website.verification_checked',
            actor: $request->user(),
            subject: $website,
            metadata: [
                'method' => $method->value,
                'status' => $result['status']->value,
                'detected' => $result['detected'],
            ],
            ipAddress: $request->ip(),
        );

        $flashType = ($result['verified'] || $result['detected']) ? 'status' : 'error';

        return redirect()
            ->route('websites.show', $website)
            ->with($flashType, $result['message']);
    }

    public function sync(Request $request, Website $website): RedirectResponse
    {
        abort_unless($this->accessService->canManage($request->user(), $website), 403);

        $run = $this->jobTracker->startPending(
            module: 'Website Connections',
            jobName: "Analisis & Sinkronisasi {$website->name}",
            user: $request->user(),
            subjectType: Website::class,
            subjectId: $website->id,
        );

        $this->jobTracker->markProcessing($run);
        $connector = $this->connectorFactory->forWebsite($website);
        $result = $connector->syncWebsite($website, $request->user());

        if ($result['status'] === 'completed') {
            $this->jobTracker->markCompleted($run, processedItems: (int) $result['pages_discovered']);
        } else {
            $this->jobTracker->markFailed($run, (string) ($result['error'] ?? 'Sinkronisasi website gagal.'));
        }

        $this->activityLogger->log(
            action: 'website.synced',
            actor: $request->user(),
            subject: $website,
            metadata: [
                'platform' => $website->platform->value,
                'status' => $result['status'],
                'pages_discovered' => $result['pages_discovered'],
                'articles_synced' => $result['articles_synced'],
            ],
            ipAddress: $request->ip(),
        );

        if ($result['status'] !== 'completed') {
            return redirect()
                ->route('websites.show', $website)
                ->with('error', 'Sinkronisasi website gagal: '.($result['error'] ?? 'Terjadi kendala koneksi.'));
        }

        return redirect()
            ->route('websites.show', $website)
            ->with('status', "Analisis & sinkronisasi {$website->name} selesai ({$result['pages_discovered']} halaman terdeteksi, {$result['articles_synced']} entri baru).");
    }

    public function previewGscCsv(Request $request, Website $website): RedirectResponse
    {
        abort_unless($this->accessService->canManage($request->user(), $website), 403);

        $validated = $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ]);

        $file = $request->file('csv_file');
        $rawCsv = (string) file_get_contents($file->getRealPath());
        $preview = $this->csvImportService->preview($rawCsv);

        if (! $preview['ok']) {
            return redirect()
                ->route('websites.show', $website)
                ->with('error', (string) ($preview['error'] ?? 'File CSV tidak valid.'));
        }

        $token = Str::uuid()->toString();
        $stagingPath = "gsc-csv-staging/{$website->id}_{$token}.csv";
        Storage::disk('local')->put($stagingPath, $rawCsv);

        $request->session()->put('gsc_csv_preview_'.$website->id, [
            'token' => $token,
            'staging_path' => $stagingPath,
            'filename' => $file->getClientOriginalName(),
            'start_date' => (string) $validated['start_date'],
            'end_date' => (string) $validated['end_date'],
            'report_label' => $preview['report_label'],
            'dimension_schema' => $preview['dimension_schema'],
            'total_rows' => $preview['total_rows'],
            'valid_rows' => $preview['valid_rows'],
            'skipped_rows' => $preview['skipped_rows'],
            'preview_rows' => $preview['preview_rows'],
            'warnings' => $preview['warnings'],
        ]);

        return redirect()
            ->route('websites.show', $website)
            ->with('status', "Pratinjau CSV siap ({$preview['report_label']}, {$preview['valid_rows']} baris valid). Periksa tabel pratinjau lalu klik Konfirmasi Import.");
    }

    public function confirmGscCsvImport(Request $request, Website $website): RedirectResponse
    {
        abort_unless($this->accessService->canManage($request->user(), $website), 403);

        $validated = $request->validate([
            'preview_token' => ['required', 'string', 'max:100'],
        ]);

        $sessionKey = 'gsc_csv_preview_'.$website->id;
        $staged = $request->session()->get($sessionKey);

        if (! is_array($staged) || ($staged['token'] ?? '') !== $validated['preview_token']) {
            return redirect()
                ->route('websites.show', $website)
                ->with('error', 'Sesi pratinjau CSV tidak ditemukan atau sudah kadaluarsa. Silakan unggah ulang file CSV.');
        }

        $stagingPath = (string) ($staged['staging_path'] ?? '');
        if ($stagingPath === '' || ! Storage::disk('local')->exists($stagingPath)) {
            $request->session()->forget($sessionKey);

            return redirect()
                ->route('websites.show', $website)
                ->with('error', 'File pratinjau CSV sementara tidak ditemukan. Silakan unggah ulang file CSV.');
        }

        $rawCsv = (string) Storage::disk('local')->get($stagingPath);
        $result = $this->csvImportService->import(
            website: $website,
            actor: $request->user(),
            rawCsv: $rawCsv,
            startDate: (string) $staged['start_date'],
            endDate: (string) $staged['end_date'],
            ipAddress: $request->ip(),
        );

        Storage::disk('local')->delete($stagingPath);
        $request->session()->forget($sessionKey);

        return redirect()
            ->route('websites.show', $website)
            ->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    public function connectServiceAccount(Request $request, Website $website): RedirectResponse
    {
        abort_unless($this->accessService->canManage($request->user(), $website), 403);

        $validated = $request->validate([
            'gsc_property_url' => ['nullable', 'string', 'max:255'],
        ]);

        $result = $this->serviceAccountService->connectWebsite(
            website: $website,
            actor: $request->user(),
            requestedPropertyUrl: $validated['gsc_property_url'] ?? null,
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('websites.show', $website)
            ->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    public function mapGscProperty(Request $request, Website $website): RedirectResponse
    {
        abort_unless($this->accessService->canManage($request->user(), $website), 403);

        $validated = $request->validate([
            'gsc_property_url' => ['required', 'string', 'max:255'],
        ]);

        $propertyUrl = trim((string) $validated['gsc_property_url']);
        $propertyType = str_starts_with($propertyUrl, 'sc-domain:') ? 'domain' : 'url_prefix';

        $matchedConnection = GscConnection::query()
            ->whereNull('disconnected_at')
            ->where('auth_mode', '!=', 'csv_import')
            ->where('property_url', $propertyUrl)
            ->latest('connected_at')
            ->first();

        $website->update([
            'gsc_property_url' => $propertyUrl,
            'gsc_property_type' => $propertyType,
            'gsc_auth_mode' => $matchedConnection?->auth_mode ?? $website->gsc_auth_mode,
            'gsc_connection_status' => $matchedConnection !== null ? 'connected' : $website->gsc_connection_status,
            'gsc_connected_at' => $matchedConnection !== null ? now() : $website->gsc_connected_at,
        ]);

        if ($matchedConnection !== null) {
            $matchedConnection->update(['website_id' => $website->id]);
        }

        $this->activityLogger->log(
            action: 'website.gsc_mapped',
            actor: $request->user(),
            subject: $website,
            metadata: ['property_url' => $propertyUrl, 'property_type' => $propertyType],
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('websites.show', $website)
            ->with('status', "Properti Google Search Console ({$propertyUrl}) berhasil dipetakan ke {$website->name}.");
    }

    public function disconnectGsc(Request $request, Website $website): RedirectResponse
    {
        abort_unless($this->accessService->canManage($request->user(), $website), 403);

        $website->update([
            'gsc_property_url' => null,
            'gsc_auth_mode' => null,
            'gsc_connection_status' => 'disconnected',
            'gsc_connected_at' => null,
            'gsc_last_error' => null,
        ]);
        GscConnection::query()->where('website_id', $website->id)->update(['website_id' => null]);

        $this->activityLogger->log(
            action: 'website.gsc_disconnected',
            actor: $request->user(),
            subject: $website,
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('websites.show', $website)
            ->with('status', "Pemetaan Google Search Console untuk {$website->name} berhasil dilepaskan.");
    }

    public function switch(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
        ]);

        $website = Website::query()->findOrFail((int) $validated['website_id']);
        $this->accessService->switchWebsite($request, $website);

        return back()->with('status', "Website aktif diubah ke: {$website->name} ({$website->domain}).");
    }

    public function destroy(Request $request, Website $website): RedirectResponse
    {
        abort_unless($this->accessService->canManage($request->user(), $website), 403);

        $name = $website->name;
        $website->delete();

        $this->activityLogger->log(
            action: 'website.deleted',
            actor: $request->user(),
            subject: $website,
            metadata: ['domain' => $website->domain],
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('websites.index')
            ->with('status', "Website {$name} berhasil diarsipkan. Data historis artikel dan audit tetap terjaga.");
    }
}
