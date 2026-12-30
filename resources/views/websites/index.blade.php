@extends('layouts.app')

@section('title', 'Website Connections')
@section('breadcrumb', 'SEO TRACKER / Websites')
@section('page_title', 'Website Connections')

@section('content')
    <x-nb.page-header
        title="Website Connections"
        description="Kelola domain website yang dipantau, verifikasi kepemilikan, dan koneksi Google Search Console."
        :accent="true"
    >
        <x-slot:actions>
            @if ($canManage)
                <a href="{{ route('websites.create') }}" class="btn-nb btn-nb-primary btn-nb-sm">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                    <span>Tambah Website</span>
                </a>
            @endif
        </x-slot:actions>
    </x-nb.page-header>

    @if ($websites->isEmpty())
        <x-nb.state
            variant="empty"
            icon="bi-globe2"
            title="Belum ada website terdaftar"
            description="Tambahkan domain website pertama Anda melalui panduan langkah demi langkah untuk memulai audit SEO dan pemantauan Search Console."
        >
            @if ($canManage)
                <x-slot:actions>
                    <a href="{{ route('websites.create') }}" class="btn-nb btn-nb-primary btn-nb-sm">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i>
                        <span>Tambah Website Pertama</span>
                    </a>
                </x-slot:actions>
            @endif
        </x-nb.state>
    @else
        <div class="saas-grid-cards saas-grid-cards-2">
            @foreach ($websites as $website)
                @php
                    $isCurrent = $activeWebsite?->id === $website->id;
                @endphp
                <article class="saas-entity-card">
                    <div class="saas-entity-card-header">
                        <div class="saas-entity-card-title-group">
                            <h2 class="saas-entity-card-title">{{ $website->name }}</h2>
                            <div class="saas-entity-card-meta text-truncate">{{ $website->domain }} · {{ $website->platform->label() }}</div>
                        </div>
                        <div class="saas-entity-card-badge">
                            <x-nb.badge :variant="$website->verification_status->badgeVariant()">
                                {{ $website->verification_status->label() }}
                            </x-nb.badge>
                        </div>
                    </div>

                    <div class="saas-entity-card-body">
                        <div class="saas-entity-card-specs">
                            <div class="saas-limit-pill">
                                <span class="text-muted">Google Search Console</span>
                                <strong>
                                    @if ($website->isGscConnected())
                                        Terhubung
                                    @elseif ($website->gsc_connection_status === 'manual_csv')
                                        Manual CSV
                                    @else
                                        Belum Terhubung
                                    @endif
                                </strong>
                            </div>
                            <div class="saas-limit-pill">
                                <span class="text-muted">Konten Terdata</span>
                                <strong>{{ number_format((int) $website->active_articles_count) }} artikel</strong>
                            </div>
                        </div>

                        @if ($website->last_sync_error)
                            <div class="small text-warning-emphasis bg-warning-subtle border rounded px-2 py-1">
                                <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
                                {{ \Illuminate\Support\Str::limit($website->last_sync_error, 110) }}
                            </div>
                        @endif
                    </div>

                    <div class="saas-entity-card-footer">
                        <div class="saas-entity-card-footer-info">
                            @if ($isCurrent)
                                <x-nb.badge variant="pass">Website Aktif</x-nb.badge>
                            @else
                                <span>{{ $website->isDomainProperty() ? 'Domain Property' : 'URL-Prefix' }}</span>
                            @endif
                        </div>

                        <div class="saas-entity-card-actions">
                            <a href="{{ route('websites.show', $website) }}" class="btn-nb btn-nb-outline btn-nb-sm">
                                <i class="bi bi-sliders" aria-hidden="true"></i>
                                <span>Setup</span>
                            </a>

                            <x-nb.action-menu label="Aksi lainnya untuk {{ $website->name }}">
                                @if (! $isCurrent)
                                    <form method="POST" action="{{ route('websites.switch') }}">
                                        @csrf
                                        <input type="hidden" name="website_id" value="{{ $website->id }}">
                                        <button type="submit" class="dropdown-item">
                                            <i class="bi bi-check2-circle" aria-hidden="true"></i>
                                            <span>Jadikan Website Aktif</span>
                                        </button>
                                    </form>
                                @endif
                                <a href="{{ route('websites.show', ['website' => $website, 'step' => 'verify']) }}" class="dropdown-item">
                                    <i class="bi bi-patch-check" aria-hidden="true"></i>
                                    <span>Verifikasi Kepemilikan</span>
                                </a>
                                <a href="{{ route('websites.show', ['website' => $website, 'step' => 'gsc']) }}" class="dropdown-item">
                                    <i class="bi bi-google" aria-hidden="true"></i>
                                    <span>Hubungkan GSC</span>
                                </a>
                                <a href="{{ route('websites.show', ['website' => $website, 'step' => 'settings']) }}" class="dropdown-item">
                                    <i class="bi bi-gear" aria-hidden="true"></i>
                                    <span>Pengaturan Website</span>
                                </a>
                            </x-nb.action-menu>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
@endsection
