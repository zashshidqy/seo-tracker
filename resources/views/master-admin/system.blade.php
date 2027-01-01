@extends('layouts.master-admin')

@section('title', 'Queue & System Health')
@section('page_title', 'System Health & Queue Monitor')

@php
    $tz = (string) config('app.timezone', 'Asia/Jakarta');
    $checkedAt = isset($health['checked_at']) ? $health['checked_at']->timezone($tz)->format('d M Y, H:i').' '.$tz : '—';
@endphp

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h2 class="h4 fw-bold mb-1">Kesehatan Sistem &amp; Antrean Latar Belakang</h2>
            <p class="small text-muted mb-0">
                Pemantauan database, koneksi Google API, WordPress connector, dan status job queue (Diperiksa: {{ $checkedAt }}).
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('monitoring.index') }}" class="btn-nb btn-nb-sm btn-nb-outline">Detail Monitoring</a>
            <a href="{{ route('operations.index') }}" class="btn-nb btn-nb-sm btn-nb-primary">Kelola Failed Jobs</a>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Status Keseluruhan" :value="$health['overall']['status']" icon="bi-heart-pulse-fill" source="Live Check" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Database" :value="$health['database']['status']" icon="bi-database-check" :source="$health['database']['detail'] ?? 'Connection'" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Pending Jobs" :value="(string) $pendingJobs" icon="bi-hourglass-split" source="Queue Table" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Failed Jobs" :value="(string) $failedJobs" icon="bi-exclamation-octagon" source="Queue Table" />
        </div>
    </div>

    {{-- Detailed Infrastructure Components (Moved cleanly out of customer /dashboard) --}}
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-6 col-xl-3">
            <x-nb.card title="Aplikasi & Database">
                <div class="mb-2"><x-nb.badge :variant="$health['database']['variant'] ?? 'info'">{{ $health['database']['status'] }}</x-nb.badge></div>
                <p class="small text-muted mb-0">{{ $health['database']['detail'] ?? 'Koneksi database aktif.' }}</p>
            </x-nb.card>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <x-nb.card title="Google API (GSC)">
                <div class="mb-2"><x-nb.badge :variant="$health['google']['variant'] ?? 'info'">{{ $health['google']['status'] ?? 'Unknown' }}</x-nb.badge></div>
                <p class="small text-muted mb-0">{{ $health['google']['detail'] ?? 'Status koneksi Google Search Console.' }}</p>
            </x-nb.card>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <x-nb.card title="WordPress & Yoast">
                <div class="mb-2"><x-nb.badge :variant="$health['wordpress']['variant'] ?? 'info'">{{ $health['wordpress']['status'] ?? 'Unknown' }}</x-nb.badge></div>
                <p class="small text-muted mb-0">{{ $health['wordpress']['detail'] ?? 'Status sinkronisasi WordPress.' }}</p>
            </x-nb.card>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <x-nb.card title="Antrean & Audit">
                <div class="mb-2"><x-nb.badge :variant="$health['queue']['variant'] ?? 'info'">{{ $health['queue']['status'] ?? 'Unknown' }}</x-nb.badge></div>
                <p class="small text-muted mb-0">{{ $health['queue']['detail'] ?? 'Status worker antrean.' }}</p>
            </x-nb.card>
        </div>
    </div>

    <x-nb.card title="Failed Jobs Terbaru">
        @if ($recentFailedJobs->isEmpty())
            <x-nb.state variant="empty" title="Tidak ada failed job" description="Seluruh proses background berjalan sehat tanpa kegagalan antrean." />
        @else
            <x-nb.table>
                <x-slot:head>
                    <tr><th>UUID</th><th>Queue</th><th>Gagal Pada</th></tr>
                </x-slot:head>
                @foreach ($recentFailedJobs as $job)
                    <tr>
                        <td class="small font-monospace">{{ $job->uuid }}</td>
                        <td class="small">{{ $job->queue }}</td>
                        <td class="small text-muted">{{ $job->failed_at }}</td>
                    </tr>
                @endforeach
            </x-nb.table>
        @endif
    </x-nb.card>
@endsection
