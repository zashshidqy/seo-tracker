<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') — {{ config('app.name', 'SEO TRACKER') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <a href="#main-content" class="nb-skip-link">Lewati ke konten utama</a>

    <div class="nb-shell">
        @include('partials.sidebar')
        <div id="nbSidebarBackdrop" class="nb-drawer-backdrop" data-drawer-backdrop aria-hidden="true"></div>

        <div class="nb-main-wrapper">
            @include('partials.topbar')

            <main id="main-content" class="nb-content" tabindex="-1">
                <div class="nb-content-inner">
                    @if (! empty($masterSupportContext))
                        <div class="ma-support-banner mb-3" role="status">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <div class="small d-flex flex-wrap align-items-center gap-2">
                                    <span class="nb-badge {{ $masterSupportContext['is_read_only'] ? 'nb-badge-info' : 'nb-badge-warning' }}">
                                        {{ $masterSupportContext['is_read_only'] ? 'READ-ONLY SUPPORT' : 'READ-WRITE SUPPORT' }}
                                    </span>
                                    <span>
                                        <strong>Mode Support Master Admin Aktif</strong> — Workspace:
                                        <strong>{{ $masterSupportContext['company']->name }}</strong>
                                        (Alasan: {{ $masterSupportContext['reason'] }} · Berakhir {{ $masterSupportContext['expires_at']->timezone(config('app.timezone'))->format('H:i') }} WIB).
                                    </span>
                                </div>
                                <form method="POST" action="{{ route('master-admin.support-exit') }}" class="m-0">
                                    @csrf
                                    <button type="submit" class="btn-nb btn-nb-sm btn-nb-primary">
                                        <i class="bi bi-box-arrow-left" aria-hidden="true"></i>
                                        <span>Keluar Support Session</span>
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endif
                    @if (! empty($maintenanceStatus['enabled']))
                        <x-nb.alert variant="warning" title="Maintenance Mode Sedang Aktif" class="mb-3">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <span>
                                    Pengunjung non-admin sedang melihat halaman pemeliharaan (HTTP 503).
                                    @if (! empty($maintenanceStatus['eta_formatted']))
                                        Estimasi selesai: <strong>{{ $maintenanceStatus['eta_formatted'] }}</strong>.
                                    @endif
                                </span>
                                @if (auth()->user()?->isAdmin())
                                    <a href="{{ route('settings.edit') }}" class="btn-nb btn-nb-sm">
                                        <i class="bi bi-sliders" aria-hidden="true"></i>
                                        Kelola di Settings
                                    </a>
                                @endif
                            </div>
                        </x-nb.alert>
                    @endif
                    @include('partials.alerts')
                    @include('partials.queue-status-bar')
                    @yield('content')
                </div>
            </main>
        </div>
    </div>

    @include('partials.mobile-nav')

    @stack('scripts')
</body>
</html>
