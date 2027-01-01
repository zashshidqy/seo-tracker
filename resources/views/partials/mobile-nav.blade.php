@php
    $currentUser = auth()->user();
    $isMasterAdmin = $currentUser?->isMasterAdmin() ?? false;
    $isAdmin = $isMasterAdmin;
    $featureAiAssistant = (bool) config('seo.features.ai_assistant', false);
    $featureRankingBeta = (bool) ($rankingBetaEnabled ?? config('seo.features.ranking_monitor_beta', true));

    $mobileActive = [
        'dashboard' => request()->routeIs('dashboard', 'monitoring.index'),
        'articles' => request()->routeIs('articles.*'),
        'seo_tools' => request()->routeIs(
            'seo-analysis.*',
            'audits.*',
            'seo-issues.*',
            'ranking-monitor.*',
            'ai.*'
        ),
        'performance' => request()->routeIs('performance.index', 'google.sync-runs.index', 'keyword-inventory.*', 'competitors.*'),
        'more' => request()->routeIs(
            'reports.*',
            'websites.*',
            'company.*',
            'support-tickets.*',
            'profile.*',
            'settings.*',
            'users.*',
            'operations.*',
            'admin.data-management.*',
            'admin.subscriptions.*',
            'google.connection.*',
            'google.connect',
            'google.callback'
        ),
    ];
@endphp

@if ($currentUser)
    <nav class="nb-mobile-nav d-lg-none" aria-label="Navigasi utama mobile">
        <a
            href="{{ route('dashboard') }}"
            class="nb-mobile-nav-item {{ $mobileActive['dashboard'] ? 'is-active' : '' }}"
            @if ($mobileActive['dashboard']) aria-current="true" @endif
        >
            <i class="bi bi-grid-1x2-fill" aria-hidden="true"></i>
            <span>Dashboard</span>
        </a>

        <a
            href="{{ route('articles.index') }}"
            class="nb-mobile-nav-item {{ $mobileActive['articles'] ? 'is-active' : '' }}"
            @if ($mobileActive['articles']) aria-current="true" @endif
        >
            <i class="bi bi-file-earmark-text-fill" aria-hidden="true"></i>
            <span>Articles</span>
        </a>

        <button
            type="button"
            class="nb-mobile-nav-item {{ $mobileActive['seo_tools'] ? 'is-active' : '' }}"
            data-sheet-open="nbMobileSeoToolsSheet"
            aria-haspopup="dialog"
            aria-controls="nbMobileSeoToolsSheet"
            aria-expanded="false"
        >
            <i class="bi bi-tools" aria-hidden="true"></i>
            <span>SEO Tools</span>
        </button>

        <a
            href="{{ route('performance.index') }}"
            class="nb-mobile-nav-item {{ $mobileActive['performance'] ? 'is-active' : '' }}"
            @if ($mobileActive['performance']) aria-current="true" @endif
        >
            <i class="bi bi-graph-up-arrow" aria-hidden="true"></i>
            <span>Search</span>
        </a>

        <button
            type="button"
            class="nb-mobile-nav-item {{ $mobileActive['more'] ? 'is-active' : '' }}"
            data-sheet-open="nbMobileMoreSheet"
            aria-haspopup="dialog"
            aria-controls="nbMobileMoreSheet"
            aria-expanded="false"
        >
            <i class="bi bi-grid-fill" aria-hidden="true"></i>
            <span>More</span>
        </button>
    </nav>

    <div id="nbSheetBackdrop" class="nb-sheet-backdrop d-lg-none" aria-hidden="true"></div>

    {{-- Bottom Sheet: SEO Tools --}}
    <div
        id="nbMobileSeoToolsSheet"
        class="nb-bottom-sheet d-lg-none"
        role="dialog"
        aria-modal="true"
        aria-labelledby="nbMobileSeoToolsTitle"
        aria-hidden="true"
    >
        <div class="nb-sheet-handle" aria-hidden="true"></div>
        <div class="nb-sheet-header">
            <h2 id="nbMobileSeoToolsTitle" class="nb-sheet-title">SEO Analysis</h2>
            <button type="button" class="btn-nb btn-nb-sm" data-sheet-close aria-label="Tutup menu SEO Tools">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </div>
        <div class="nb-sheet-grid">
            <a href="{{ route('seo-analysis.index') }}" class="nb-sheet-link {{ request()->routeIs('seo-analysis.*') ? 'is-active' : '' }}">
                <i class="bi bi-speedometer2" aria-hidden="true"></i>
                <div>
                    <div class="fw-bold">SEO Analysis Hub</div>
                    <div class="small text-muted">5 pilar kesehatan &amp; halaman</div>
                </div>
            </a>
            <a href="{{ route('audits.index') }}" class="nb-sheet-link {{ request()->routeIs('audits.index', 'audits.show') ? 'is-active' : '' }}">
                <i class="bi bi-search" aria-hidden="true"></i>
                <div>
                    <div class="fw-bold">Site Audit</div>
                    <div class="small text-muted">Pemeriksaan SEO halaman</div>
                </div>
            </a>
            <a href="{{ route('audits.compare') }}" class="nb-sheet-link {{ request()->routeIs('audits.compare') ? 'is-active' : '' }}">
                <i class="bi bi-clock-history" aria-hidden="true"></i>
                <div>
                    <div class="fw-bold">Audit History</div>
                    <div class="small text-muted">Bandingkan snapshot</div>
                </div>
            </a>
            <a href="{{ route('seo-issues.index') }}" class="nb-sheet-link {{ request()->routeIs('seo-issues.*') ? 'is-active' : '' }}">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                <div>
                    <div class="fw-bold">SEO Issues</div>
                    <div class="small text-muted">Daftar temuan &amp; status</div>
                </div>
            </a>
            @if ($featureRankingBeta)
                <a href="{{ route('ranking-monitor.index') }}" class="nb-sheet-link {{ request()->routeIs('ranking-monitor.*') ? 'is-active' : '' }}">
                    <i class="bi bi-bar-chart-steps" aria-hidden="true"></i>
                    <div>
                        <div class="fw-bold d-flex align-items-center gap-1">
                            <span>Rank Tracking</span>
                            <span class="nb-badge nb-badge-warning">BETA</span>
                        </div>
                        <div class="small text-muted">Posisi organik artikel</div>
                    </div>
                </a>
            @endif
            @if ($featureAiAssistant)
                <a href="{{ route('ai.assistant.index') }}" class="nb-sheet-link {{ request()->routeIs('ai.assistant.*') ? 'is-active' : '' }}">
                    <i class="bi bi-stars" aria-hidden="true"></i>
                    <div>
                        <div class="fw-bold">AI SEO Assistant</div>
                        <div class="small text-muted">Rekomendasi Gemini AI</div>
                    </div>
                </a>
                <a href="{{ route('ai.usage.index') }}" class="nb-sheet-link {{ request()->routeIs('ai.usage.index') ? 'is-active' : '' }}">
                    <i class="bi bi-lightning-charge-fill" aria-hidden="true"></i>
                    <div>
                        <div class="fw-bold">AI Usage &amp; Credits</div>
                        <div class="small text-muted">Kuota &amp; histori AI</div>
                    </div>
                </a>
            @endif
        </div>
    </div>

    {{-- Bottom Sheet: More (Reports, Profile, Health & Admin Controls for Admin only) --}}
    <div
        id="nbMobileMoreSheet"
        class="nb-bottom-sheet d-lg-none"
        role="dialog"
        aria-modal="true"
        aria-labelledby="nbMobileMoreTitle"
        aria-hidden="true"
    >
        <div class="nb-sheet-handle" aria-hidden="true"></div>
        <div class="nb-sheet-header">
            <h2 id="nbMobileMoreTitle" class="nb-sheet-title">Menu Lainnya</h2>
            <button type="button" class="btn-nb btn-nb-sm" data-sheet-close aria-label="Tutup menu lainnya">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </div>

        {{-- Account Summary inside More Sheet (replaces mobile header account dropdown) --}}
        <div class="nb-sheet-account mb-3">
            <div class="min-w-0 flex-grow-1">
                <div class="fw-bold small text-truncate">{{ $currentUser->name }}</div>
                <div class="text-muted small text-truncate">{{ $currentUser->email }}</div>
            </div>
            <x-nb.badge variant="primary" icon="bi-shield-check" class="flex-shrink-0">
                {{ ($activeCompanyRole ?? null)?->label() ?? $currentUser->role?->label() ?? 'User' }}
            </x-nb.badge>
        </div>

        <div class="nb-sheet-grid">
            <a href="{{ route('keyword-inventory.index') }}" class="nb-sheet-link {{ request()->routeIs('keyword-inventory.*') ? 'is-active' : '' }}">
                <i class="bi bi-key-fill" aria-hidden="true"></i>
                <div>
                    <div class="fw-bold">Keyword Inventory</div>
                    <div class="small text-muted">Inventaris keyword website</div>
                </div>
            </a>
            <a href="{{ route('competitors.index') }}" class="nb-sheet-link {{ request()->routeIs('competitors.*') ? 'is-active' : '' }}">
                <i class="bi bi-binoculars" aria-hidden="true"></i>
                <div>
                    <div class="fw-bold">Competitor Intelligence</div>
                    <div class="small text-muted">Discovery &amp; analisis kompetitor</div>
                </div>
            </a>
            <a href="{{ route('reports.index') }}" class="nb-sheet-link {{ request()->routeIs('reports.*') ? 'is-active' : '' }}">
                <i class="bi bi-file-earmark-bar-graph-fill" aria-hidden="true"></i>
                <div>
                    <div class="fw-bold">Reports</div>
                    <div class="small text-muted">Laporan PDF &amp; Excel</div>
                </div>
            </a>
            <a href="{{ route('support-tickets.index') }}" class="nb-sheet-link {{ request()->routeIs('support-tickets.*') ? 'is-active' : '' }}">
                <i class="bi bi-life-preserver" aria-hidden="true"></i>
                <div>
                    <div class="fw-bold">Support Tickets</div>
                    <div class="small text-muted">Bantuan &amp; tiket dukungan</div>
                </div>
            </a>
            <a href="{{ route('profile.show') }}" class="nb-sheet-link {{ request()->routeIs('profile.*') ? 'is-active' : '' }}">
                <i class="bi bi-person-badge-fill" aria-hidden="true"></i>
                <div>
                    <div class="fw-bold">Profile</div>
                    <div class="small text-muted">Akun &amp; keamanan</div>
                </div>
            </a>
            @if ($isMasterAdmin)
                <a href="{{ route('monitoring.index') }}" class="nb-sheet-link {{ request()->routeIs('monitoring.index') ? 'is-active' : '' }}">
                    <i class="bi bi-heart-pulse-fill" aria-hidden="true"></i>
                    <div>
                        <div class="fw-bold">System Health</div>
                        <div class="small text-muted">Status layanan &amp; sync</div>
                    </div>
                </a>
            @endif
            @if ($currentUser->isMasterAdmin())
                <a href="{{ route('master-admin.dashboard') }}" class="nb-sheet-link">
                    <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
                    <div>
                        <div class="fw-bold">Master Admin Panel</div>
                        <div class="small text-muted">Kontrol platform &amp; seluruh tenant</div>
                    </div>
                </a>
            @endif
            @if (! $isAdmin && ($isActiveCompanyAdmin ?? false))
                <a href="{{ route('websites.index') }}" class="nb-sheet-link {{ request()->routeIs('websites.*') ? 'is-active' : '' }}">
                    <i class="bi bi-globe2" aria-hidden="true"></i>
                    <div>
                        <div class="fw-bold">Websites &amp; GSC</div>
                        <div class="small text-muted">Verifikasi &amp; koneksi website</div>
                    </div>
                </a>
                <a href="{{ route('company.team.index') }}" class="nb-sheet-link {{ request()->routeIs('company.team.*') ? 'is-active' : '' }}">
                    <i class="bi bi-people-fill" aria-hidden="true"></i>
                    <div>
                        <div class="fw-bold">Team Members</div>
                        <div class="small text-muted">Undang &amp; kelola tim perusahaan</div>
                    </div>
                </a>
                <a href="{{ route('company.subscription.index') }}" class="nb-sheet-link {{ request()->routeIs('company.subscription.*') ? 'is-active' : '' }}">
                    <i class="bi bi-credit-card-2-front" aria-hidden="true"></i>
                    <div>
                        <div class="fw-bold">My Subscription</div>
                        <div class="small text-muted">Paket, trial &amp; penggunaan kuota</div>
                    </div>
                </a>
                <a href="{{ route('company.settings.edit') }}" class="nb-sheet-link {{ request()->routeIs('company.settings.*') ? 'is-active' : '' }}">
                    <i class="bi bi-building-gear" aria-hidden="true"></i>
                    <div>
                        <div class="fw-bold">Company Settings</div>
                        <div class="small text-muted">Profil &amp; ekspor data perusahaan</div>
                    </div>
                </a>
            @endif
            @if ($isAdmin)
                <a href="{{ route('websites.index') }}" class="nb-sheet-link {{ request()->routeIs('websites.*') ? 'is-active' : '' }}">
                    <i class="bi bi-globe2" aria-hidden="true"></i>
                    <div>
                        <div class="fw-bold">Website Connections</div>
                        <div class="small text-muted">Multi-website &amp; verifikasi</div>
                    </div>
                </a>
                <a href="{{ route('google.connection.show') }}" class="nb-sheet-link {{ request()->routeIs('google.connection.*') ? 'is-active' : '' }}">
                    <i class="bi bi-google" aria-hidden="true"></i>
                    <div>
                        <div class="fw-bold">Google Connection</div>
                        <div class="small text-muted">OAuth Search Console</div>
                    </div>
                </a>
                <a href="{{ route('settings.edit') }}" class="nb-sheet-link {{ request()->routeIs('settings.edit') ? 'is-active' : '' }}">
                    <i class="bi bi-sliders" aria-hidden="true"></i>
                    <div>
                        <div class="fw-bold">Settings</div>
                        <div class="small text-muted">Maintenance &amp; crawler</div>
                    </div>
                </a>
                <a href="{{ route('users.index') }}" class="nb-sheet-link {{ request()->routeIs('users.*') ? 'is-active' : '' }}">
                    <i class="bi bi-people-fill" aria-hidden="true"></i>
                    <div>
                        <div class="fw-bold">User Management</div>
                        <div class="small text-muted">Kelola akun &amp; role</div>
                    </div>
                </a>
                <a href="{{ route('operations.index') }}" class="nb-sheet-link {{ request()->routeIs('operations.index') ? 'is-active' : '' }}">
                    <i class="bi bi-activity" aria-hidden="true"></i>
                    <div>
                        <div class="fw-bold">Operations</div>
                        <div class="small text-muted">Queue &amp; failed jobs</div>
                    </div>
                </a>
                <a href="{{ route('admin.data-management.index') }}" class="nb-sheet-link {{ request()->routeIs('admin.data-management.*') ? 'is-active' : '' }}">
                    <i class="bi bi-database-gear" aria-hidden="true"></i>
                    <div>
                        <div class="fw-bold">Data Management</div>
                        <div class="small text-muted">Reset data SEO terkendali</div>
                    </div>
                </a>
                <a href="{{ route('admin.subscriptions.index') }}" class="nb-sheet-link {{ request()->routeIs('admin.subscriptions.*') ? 'is-active' : '' }}">
                    <i class="bi bi-credit-card-2-front" aria-hidden="true"></i>
                    <div>
                        <div class="fw-bold">Subscriptions</div>
                        <div class="small text-muted">Paket, trial &amp; internal mode</div>
                    </div>
                </a>
                @if ($featureAiAssistant)
                    <a href="{{ route('ai.usage.admin') }}" class="nb-sheet-link {{ request()->routeIs('ai.usage.admin') ? 'is-active' : '' }}">
                        <i class="bi bi-cpu-fill" aria-hidden="true"></i>
                        <div>
                            <div class="fw-bold">AI Admin &amp; Quotas</div>
                            <div class="small text-muted">Pengaturan Gemini AI</div>
                        </div>
                    </a>
                @endif
            @endif
        </div>

        <div class="mt-3 pt-3 border-top border-dark">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn-nb btn-nb-danger w-100">
                    <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                    <span>Keluar Akun</span>
                </button>
            </form>
        </div>
    </div>
@endif
