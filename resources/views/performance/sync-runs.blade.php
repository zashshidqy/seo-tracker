@extends('layouts.app')

@section('title', 'Riwayat Sync GSC — ' . config('app.name', 'SEO TRACKER'))
@section('breadcrumb', 'SEO TRACKER / Monitoring / GSC Performance / Riwayat Sync')
@section('page_title', 'Riwayat Sinkronisasi GSC')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <p class="text-muted small mb-0">
            Catatan eksekusi sinkronisasi Google Search Console API (status, rentang tanggal PT, jumlah baris, dan kode error aman).
        </p>
        <a href="{{ route('performance.index') }}" class="btn-nb btn-nb-sm">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            Kembali ke GSC Performance
        </a>
    </div>

    @if ($runs->isEmpty())
        <x-nb.state
            variant="empty"
            icon="bi-clock-history"
            title="Belum Ada Riwayat Sinkronisasi GSC"
            description="Belum pernah ada sinkronisasi Google Search Console yang dijalankan."
        >
            <x-slot:actions>
                <a href="{{ route('performance.index') }}" class="btn-nb btn-nb-primary btn-nb-sm">
                    Buka GSC Performance
                </a>
            </x-slot:actions>
        </x-nb.state>
    @else
        <x-nb.table caption="Daftar riwayat eksekusi sinkronisasi Google Search Console">
            <x-slot:toolbar>
                <div class="fw-bold">Eksekusi Sync Terbaru</div>
                <span class="nb-badge nb-badge-neutral">{{ number_format($runs->total()) }} total run</span>
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <th scope="col">ID</th>
                    <th scope="col">Properti &amp; Tipe</th>
                    <th scope="col">Dimensi</th>
                    <th scope="col">Periode (PT)</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-end">Baris</th>
                    <th scope="col">Waktu ({{ config('app.timezone') }})</th>
                    <th scope="col">Catatan Error</th>
                </tr>
            </x-slot:head>

            @foreach ($runs as $run)
                @php
                    $statusVariant = match ($run->status->value) {
                        'completed' => 'pass',
                        'partial' => 'warning',
                        'failed' => 'fail',
                        'running' => 'info',
                        default => 'neutral',
                    };
                @endphp
                <tr>
                    <td class="fw-bold">#{{ $run->id }}</td>
                    <td>
                        <div class="fw-semibold text-break">{{ $run->property_url }}</div>
                        <div class="small text-muted">
                            {{ $run->report_type?->label() ?? 'Web' }} • {{ $run->data_state?->label() ?? 'Final' }}
                        </div>
                    </td>
                    <td>
                        <span class="nb-badge nb-badge-neutral">
                            {{ implode(', ', (array) $run->dimension_schema) }}
                        </span>
                    </td>
                    <td class="small">
                        {{ $run->start_date?->toDateString() }}<br>
                        <span class="text-muted">s.d. {{ $run->end_date?->toDateString() }}</span>
                    </td>
                    <td>
                        <x-nb.badge :variant="$statusVariant">{{ $run->status->label() }}</x-nb.badge>
                    </td>
                    <td class="text-end fw-bold">{{ number_format((int) $run->rows_received) }}</td>
                    <td class="small">
                        <div>Mulai: {{ $run->started_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? '—' }}</div>
                        <div class="text-muted">
                            Selesai: {{ $run->completed_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? '—' }}
                        </div>
                    </td>
                    <td class="small">
                        @if ($run->error_code || $run->error_message)
                            <div class="fw-bold text-danger">{{ $run->error_code }}</div>
                            <div class="text-muted">{{ $run->error_message }}</div>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                </tr>
            @endforeach

            @if ($runs->hasPages())
                <x-slot:pagination>
                    {{ $runs->links() }}
                </x-slot:pagination>
            @endif
        </x-nb.table>
    @endif
@endsection
