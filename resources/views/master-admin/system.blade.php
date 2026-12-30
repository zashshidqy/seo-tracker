@extends('layouts.master-admin')

@section('title', 'Queue & System Health')
@section('page_title', 'System Health & Queue Monitor')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h2 class="h4 fw-bold mb-1">Kesehatan Sistem &amp; Antrean Latar Belakang</h2>
            <p class="small text-muted mb-0">Pemantauan database, koneksi Google API, WordPress connector, dan status job queue.</p>
        </div>
        <a href="{{ route('operations.index') }}" class="btn-nb btn-nb-sm">Kelola Failed Jobs</a>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Status Keseluruhan" :value="$health['overall']['status']" icon="bi-heart-pulse-fill" source="Live Check" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Database" :value="$health['database']['status']" icon="bi-database-check" source="Connection" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Pending Jobs" :value="(string) $pendingJobs" icon="bi-hourglass-split" source="Queue Table" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Failed Jobs" :value="(string) $failedJobs" icon="bi-exclamation-octagon" source="Queue Table" />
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
