@php
    $currentUser = auth()->user();
    $isAdmin = $currentUser?->isAdmin() ?? false;

    $mobileActive = [
        'dashboard' => request()->routeIs('dashboard'),
        'monitoring' => request()->routeIs('monitoring.index'),
        'google_or_gsc' => $isAdmin
            ? request()->routeIs('google.connection.show', 'google.connect', 'google.callback')
            : request()->routeIs('performance.index', 'google.sync-runs.index'),
        'issues' => request()->routeIs('seo-issues.index', 'seo-issues.show'),
        'profile' => request()->routeIs('profile.show', 'settings.edit'),
    ];
@endphp

@if ($currentUser)
    <nav class="nb-mobile-nav d-lg-none" aria-label="Navigasi cepat mobile">
        <a
            href="{{ route('dashboard') }}"
            class="nb-mobile-nav-item {{ $mobileActive['dashboard'] ? 'is-active' : '' }}"
            @if ($mobileActive['dashboard']) aria-current="true" @endif
        >
            <i class="bi bi-grid-1x2-fill" aria-hidden="true"></i>
            <span>Dashboard</span>
        </a>

        <a
            href="{{ route('monitoring.index') }}"
            class="nb-mobile-nav-item {{ $mobileActive['monitoring'] ? 'is-active' : '' }}"
            @if ($mobileActive['monitoring']) aria-current="true" @endif
        >
            <i class="bi bi-heart-pulse-fill" aria-hidden="true"></i>
            <span>Health</span>
        </a>

        @if ($isAdmin)
            <a
                href="{{ route('google.connection.show') }}"
                class="nb-mobile-nav-item {{ $mobileActive['google_or_gsc'] ? 'is-active' : '' }}"
                @if ($mobileActive['google_or_gsc']) aria-current="true" @endif
            >
                <i class="bi bi-google" aria-hidden="true"></i>
                <span>Google</span>
            </a>
        @else
            <a
                href="{{ route('performance.index') }}"
                class="nb-mobile-nav-item {{ $mobileActive['google_or_gsc'] ? 'is-active' : '' }}"
                @if ($mobileActive['google_or_gsc']) aria-current="true" @endif
            >
                <i class="bi bi-graph-up-arrow" aria-hidden="true"></i>
                <span>GSC</span>
            </a>
        @endif

        <a
            href="{{ route('seo-issues.index') }}"
            class="nb-mobile-nav-item {{ $mobileActive['issues'] ? 'is-active' : '' }}"
            @if ($mobileActive['issues']) aria-current="true" @endif
        >
            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
            <span>Issues</span>
        </a>

        <a
            href="{{ route('profile.show') }}"
            class="nb-mobile-nav-item {{ $mobileActive['profile'] ? 'is-active' : '' }}"
            @if ($mobileActive['profile']) aria-current="true" @endif
        >
            <i class="bi bi-person-circle" aria-hidden="true"></i>
            <span>Profil</span>
        </a>
    </nav>
@endif
