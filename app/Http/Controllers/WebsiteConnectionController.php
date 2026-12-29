<?php

namespace App\Http\Controllers;

use App\Enums\WebsitePlatform;
use App\Enums\WebsiteVerificationMethod;
use App\Models\GscConnection;
use App\Models\Website;
use App\Services\ActivityLogger;
use App\Services\Articles\DomainAllowlistService;
use App\Services\Articles\UrlNormalizer;
use App\Services\Platforms\WebsiteConnectorFactory;
use App\Services\Queue\JobProgressTracker;
use App\Services\Websites\WebsiteAccessService;
use App\Services\Websites\WebsiteVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class WebsiteConnectionController extends Controller
{
    public function __construct(
        private readonly WebsiteAccessService $accessService,
        private readonly WebsiteVerificationService $verificationService,
        private readonly WebsiteConnectorFactory $connectorFactory,
        private readonly JobProgressTracker $jobTracker,
        private readonly UrlNormalizer $urlNormalizer,
        private readonly DomainAllowlistService $allowlistService,
        private readonly ActivityLogger $activityLogger,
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
            'canManage' => $user->isAdmin(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'base_url' => ['required', 'string', 'max:255'],
            'platform' => ['required', Rule::in(WebsitePlatform::values())],
            'seo_plugin' => ['nullable', Rule::in(['none', 'yoast', 'rank_math', 'other'])],
            'description' => ['nullable', 'string', 'max:1000'],
            'sitemap_url' => ['nullable', 'url', 'max:255'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        try {
            $normalized = $this->urlNormalizer->normalize($validated['base_url']);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['base_url' => 'URL website tidak valid: '.$e->getMessage()]);
        }

        $domain = strtolower((string) parse_url($normalized, PHP_URL_HOST));
        $sanitizedHosts = $this->allowlistService->sanitizeHostList([$domain]);
        if ($sanitizedHosts === []) {
            return back()->withInput()->withErrors(['base_url' => 'Domain tidak valid atau diblokir (localhost / alamat IP tidak diizinkan).']);
        }

        $domain = $sanitizedHosts[0];
        if (Website::query()->withTrashed()->where('domain', $domain)->exists()) {
            return back()->withInput()->withErrors(['base_url' => "Domain {$domain} sudah terdaftar di Website Connections."]);
        }

        $scheme = strtolower((string) (parse_url($normalized, PHP_URL_SCHEME) ?: 'https'));
        $baseUrl = "{$scheme}://{$domain}";

        $website = Website::query()->create([
            'name' => trim((string) $validated['name']),
            'domain' => $domain,
            'base_url' => $baseUrl,
            'platform' => WebsitePlatform::from((string) $validated['platform']),
            'seo_plugin' => (string) ($validated['seo_plugin'] ?? 'none'),
            'description' => $validated['description'] ?? null,
            'sitemap_url' => $validated['sitemap_url'] ?? null,
            'status' => (string) ($validated['status'] ?? 'active'),
            'created_by' => $request->user()->id,
        ]);

        $website->users()->syncWithoutDetaching([$request->user()->id => ['access_role' => 'owner']]);
        $this->verificationService->ensureToken($website);

        $this->activityLogger->log(
            action: 'website.created',
            actor: $request->user(),
            subject: $website,
            metadata: ['domain' => $domain, 'platform' => $website->platform->value],
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('websites.show', $website)
            ->with('status', "Website {$website->name} ({$website->domain}) berhasil ditambahkan. Lanjutkan verifikasi kepemilikan atau hubungkan Google Search Console.");
    }

    public function show(Request $request, Website $website): View
    {
        abort_unless($this->accessService->canAccess($request->user(), $website), 403);

        $token = $this->verificationService->ensureToken($website);
        $activeGscConnection = GscConnection::query()
            ->whereNull('disconnected_at')
            ->where(function ($q) use ($website): void {
                $q->where('website_id', $website->id)
                    ->orWhereNull('website_id');
            })
            ->latest('connected_at')
            ->first();

        return view('websites.show', [
            'website' => $website->loadCount(['articles as active_articles_count' => fn ($q) => $q->where('is_active', true)]),
            'verificationToken' => $token,
            'verificationMethods' => WebsiteVerificationMethod::cases(),
            'platforms' => WebsitePlatform::cases(),
            'activeGscConnection' => $activeGscConnection,
            'canManage' => $request->user()->isAdmin(),
        ]);
    }

    public function update(Request $request, Website $website): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'platform' => ['required', Rule::in(WebsitePlatform::values())],
            'seo_plugin' => ['nullable', Rule::in(['none', 'yoast', 'rank_math', 'other'])],
            'description' => ['nullable', 'string', 'max:1000'],
            'sitemap_url' => ['nullable', 'url', 'max:255'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $website->update([
            'name' => trim((string) $validated['name']),
            'platform' => WebsitePlatform::from((string) $validated['platform']),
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

    public function verify(Request $request, Website $website): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $validated = $request->validate([
            'method' => ['required', Rule::in(WebsiteVerificationMethod::values())],
        ]);

        $method = WebsiteVerificationMethod::from((string) $validated['method']);
        $result = $this->verificationService->verify($website, $method);

        $this->activityLogger->log(
            action: 'website.verification_checked',
            actor: $request->user(),
            subject: $website,
            metadata: ['method' => $method->value, 'status' => $result['status']->value],
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('websites.show', $website)
            ->with($result['verified'] ? 'status' : 'error', $result['message']);
    }

    public function sync(Request $request, Website $website): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $run = $this->jobTracker->startPending(
            module: 'Website Connections',
            jobName: "Sinkronisasi Website {$website->name}",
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
            ->with('status', "Sinkronisasi {$website->name} selesai ({$result['pages_discovered']} halaman terdeteksi, {$result['articles_synced']} entri baru).");
    }

    public function mapGscProperty(Request $request, Website $website): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $validated = $request->validate([
            'gsc_property_url' => ['required', 'string', 'max:255'],
        ]);

        $propertyUrl = trim((string) $validated['gsc_property_url']);
        $website->update(['gsc_property_url' => $propertyUrl]);

        GscConnection::query()
            ->whereNull('disconnected_at')
            ->where('property_url', $propertyUrl)
            ->update(['website_id' => $website->id]);

        $this->activityLogger->log(
            action: 'website.gsc_mapped',
            actor: $request->user(),
            subject: $website,
            metadata: ['property_url' => $propertyUrl],
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('websites.show', $website)
            ->with('status', "Properti Google Search Console ({$propertyUrl}) berhasil dipetakan ke {$website->name}.");
    }

    public function disconnectGsc(Request $request, Website $website): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $website->update(['gsc_property_url' => null]);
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
        abort_unless($request->user()?->isAdmin(), 403);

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
