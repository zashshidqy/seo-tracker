@extends('layouts.app')

@section('title', 'Operations & Queue Monitor — ' . config('app.name', 'SEO TRACKER'))
@section('breadcrumb', 'SEO TRACKER / Management / Operations')
@section('page_title', 'Queue, Scheduler & Activity Monitoring')

@section('content')
    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6 col-xl-3">
            <x-nb.metric-card
                label="Queue Driver"
                :value="strtoupper($queueDriver)"
                icon="bi-hdd-stack-fill"
                accent="primary"
                meta="Scheduler dispatch only (02:30 WIB)"
            />
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <x-nb.metric-card
                label="Pending Jobs"
                :value="number_format($pendingJobsCount)"
                icon="bi-hourglass-split"
                accent="secondary"
                meta="Tabel jobs"
            />
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <x-nb.metric-card
                label="Failed Jobs"
                :value="number_format($failedJobsCount)"
                icon="bi-exclamation-octagon-fill"
                :accent="$failedJobsCount > 0 ? 'secondary' : 'support'"
                meta="Tabel failed_jobs"
            />
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <x-nb.metric-card
                label="Total Activity Logs"
                :value="number_format($activityLogs->total())"
                icon="bi-journal-text"
                meta="Audit trail internal (secret redacted)"
            />
        </div>
    </div>

    <x-nb.card title="Panduan Menjalankan Queue Worker (Windows + Laragon)" class="mb-4">
        <p class="small text-muted mb-2">
            Aplikasi menggunakan driver <code>{{ $queueDriver }}</code> (<code>retry_after = {{ config('queue.connections.database.retry_after') }}s</code>).
            Job pada tabel <code>jobs</code> tidak akan berjalan otomatis sebelum worker dijalankan melalui Laragon Terminal:
        </p>
        <div class="bg-light border border-2 border-dark rounded p-2 small mb-2">
            <code>php artisan queue:work database --queue={{ config('queue.connections.database.queue', 'default') }} --tries=3 --timeout=180 --sleep=3</code>
        </div>
        <p class="small text-muted mb-0">
            Untuk memproses seluruh antrean yang tertunda sekali jalan lalu berhenti:
            <code>php artisan queue:work database --queue={{ config('queue.connections.database.queue', 'default') }} --stop-when-empty</code>.
        </p>
    </x-nb.card>

    {{-- Failed Jobs --}}
    <div class="mb-4">
        @if ($failedJobs->isEmpty())
            <x-nb.card title="Failed Jobs">
                <p class="text-muted small mb-0">
                    Tidak ada failed job pada antrean queue. Jalankan worker dengan <code>php artisan queue:work</code>
                    dan scheduler dengan <code>php artisan schedule:run</code>.
                </p>
            </x-nb.card>
        @else
            <x-nb.table caption="Daftar failed jobs pada antrean queue">
                <x-slot:toolbar>
                    <div class="fw-bold">Failed Jobs Terbaru (Maks. 15)</div>
                    <span class="nb-badge nb-badge-danger">{{ $failedJobsCount }} gagal</span>
                </x-slot:toolbar>

                <x-slot:head>
                    <tr>
                        <th scope="col">Job</th>
                        <th scope="col">Queue</th>
                        <th scope="col">Ringkasan Error (Aman)</th>
                        <th scope="col">Gagal Pada</th>
                        <th scope="col" class="text-end">Aksi</th>
                    </tr>
                </x-slot:head>

                @foreach ($failedJobs as $job)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $job['name'] }}</div>
                            <div class="small text-muted"><code>{{ $job['uuid'] }}</code></div>
                        </td>
                        <td><span class="nb-badge nb-badge-neutral">{{ $job['queue'] }}</span></td>
                        <td class="small text-break">{{ $job['error_excerpt'] }}</td>
                        <td class="small">{{ $job['failed_at'] }}</td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1">
                                <form method="POST" action="{{ route('operations.failed-jobs.retry', $job['uuid']) }}">
                                    @csrf
                                    <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm">Retry</button>
                                </form>
                                <form
                                    method="POST"
                                    action="{{ route('operations.failed-jobs.forget', $job['uuid']) }}"
                                    onsubmit="return confirm('Hapus failed job ini dari daftar?');"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-nb btn-nb-danger btn-nb-sm">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-nb.table>
        @endif
    </div>

    {{-- Activity Logs Audit Trail --}}
    <x-nb.table caption="Audit trail activity logs sistem internal">
        <x-slot:toolbar>
            <div class="fw-bold">Activity Logs</div>
            <form method="GET" action="{{ route('operations.index') }}" class="d-flex gap-2">
                <input
                    type="search"
                    name="action"
                    class="form-control nb-input"
                    style="max-width: 240px;"
                    placeholder="Filter action (mis. gsc.)..."
                    value="{{ $actionFilter }}"
                >
                <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm">Filter</button>
            </form>
        </x-slot:toolbar>

        <x-slot:head>
            <tr>
                <th scope="col">ID</th>
                <th scope="col">Aktor</th>
                <th scope="col">Action</th>
                <th scope="col">Subject</th>
                <th scope="col">Metadata (Redacted)</th>
                <th scope="col">Waktu ({{ config('app.timezone') }})</th>
            </tr>
        </x-slot:head>

        @forelse ($activityLogs as $log)
            <tr>
                <td class="fw-bold">#{{ $log->id }}</td>
                <td>
                    @if ($log->user)
                        <div class="fw-semibold">{{ $log->user->name }}</div>
                        <div class="small text-muted">{{ $log->user->role->label() }}</div>
                    @else
                        <span class="text-muted">System / Scheduler</span>
                    @endif
                </td>
                <td><code>{{ $log->action }}</code></td>
                <td class="small">
                    @if ($log->subject_type)
                        {{ class_basename($log->subject_type) }} #{{ $log->subject_id }}
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>
                <td class="small text-break">
                    @if (! empty($log->metadata))
                        <code>{{ json_encode($log->metadata, JSON_UNESCAPED_SLASHES) }}</code>
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>
                <td class="small">
                    {{ $log->created_at?->timezone(config('app.timezone'))->format('d M Y H:i:s') }}
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="text-center text-muted py-4">Belum ada catatan aktivitas.</td>
            </tr>
        @endforelse

        @if ($activityLogs->hasPages())
            <x-slot:pagination>
                {{ $activityLogs->links() }}
            </x-slot:pagination>
        @endif
    </x-nb.table>
@endsection
