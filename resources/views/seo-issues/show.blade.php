@extends('layouts.app')

@section('title', 'SEO Issue #'.$issue->id)
@section('breadcrumb', 'SEO TRACKER / SEO Issues / Issue #'.$issue->id)
@section('page_title', 'Detail SEO Issue #'.$issue->id)

@php
    $sevVariant = match ($issue->severity?->value) {
        'critical', 'high' => 'fail',
        'medium' => 'warning',
        default => 'info',
    };
    $statusVariant = match ($issue->status?->value) {
        'resolved' => 'pass',
        'in_progress' => 'info',
        'ignored' => 'neutral',
        default => 'warning',
    };
@endphp

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <x-nb.badge :variant="$sevVariant">{{ $issue->severity?->label() }}</x-nb.badge>
            <x-nb.badge :variant="$statusVariant">{{ $issue->status?->label() }}</x-nb.badge>
            <span class="small text-muted">Rule: <code>{{ $issue->issue_key }}</code></span>
        </div>
        <div class="d-flex gap-2">
            <x-nb.button :href="route('seo-issues.index')" icon="bi-arrow-left">Daftar Issues</x-nb.button>
            <x-nb.button :href="route('audits.show', $issue->audit_id)" variant="support" icon="bi-search">
                Snapshot Audit #{{ $issue->audit_id }}
            </x-nb.button>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-lg-7 d-flex flex-column gap-4">
            <x-nb.card :title="$issue->title" :accent="true">
                <dl class="row mb-0 g-3 small">
                    <dt class="col-4 text-muted">Artikel</dt>
                    <dd class="col-8 fw-bold mb-0">
                        {{ $issue->audit?->article?->title ?: 'Tanpa Judul' }}
                        <div class="fw-normal text-muted text-break">{{ $issue->audit?->article?->normalized_url }}</div>
                    </dd>

                    <dt class="col-4 text-muted">Penjelasan Temuan</dt>
                    <dd class="col-8 mb-0">{{ $issue->description }}</dd>

                    <dt class="col-4 text-muted">Rekomendasi</dt>
                    <dd class="col-8 fw-semibold mb-0">{{ $issue->recommendation }}</dd>

                    <dt class="col-4 text-muted">Waktu Selesai</dt>
                    <dd class="col-8 mb-0">{{ $issue->resolved_at?->format('d M Y H:i') ?? 'Belum resolved' }}</dd>
                </dl>
            </x-nb.card>

            <x-nb.table caption="Riwayat perubahan status SEO issue">
                <x-slot:toolbar>
                    <div class="fw-bold">Riwayat Perubahan Status ({{ $issue->histories->count() }})</div>
                </x-slot:toolbar>

                <x-slot:head>
                    <tr>
                        <th>Waktu</th>
                        <th>Aktor</th>
                        <th>Transisi</th>
                        <th>Catatan</th>
                    </tr>
                </x-slot:head>

                @forelse ($issue->histories as $history)
                    <tr>
                        <td class="small text-muted">{{ $history->created_at?->format('d M Y H:i') }}</td>
                        <td class="small fw-semibold">{{ $history->user?->name ?? 'Sistem' }}</td>
                        <td class="small">
                            <span class="fw-semibold">{{ $history->old_status?->label() ?? '—' }}</span>
                            →
                            <span class="fw-bold">{{ $history->new_status?->label() }}</span>
                        </td>
                        <td class="small">{{ $history->note ?: '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="p-4">
                            <x-nb.state variant="empty" title="Belum ada perubahan status" description="Perubahan status issue oleh Admin atau SEO Staff akan tercatat di sini secara permanen." />
                        </td>
                    </tr>
                @endforelse
            </x-nb.table>
        </div>

        <div class="col-12 col-lg-5">
            @can('update', $issue)
                <x-nb.card title="Perbarui Status Issue">
                    <form method="POST" action="{{ route('seo-issues.update', $issue) }}" data-submit-lock>
                        @csrf
                        @method('PATCH')

                        <x-nb.select
                            name="status"
                            label="Status Baru"
                            :options="collect($statuses)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()"
                            :selected="$issue->status?->value"
                            :required="true"
                        />

                        <x-nb.textarea
                            name="note"
                            label="Catatan Tindak Lanjut (Opsional)"
                            placeholder="Contoh: Meta description sudah diperbarui di WordPress, menunggu audit ulang."
                            helper="Perubahan status issue tidak mengubah skor atau snapshot audit historis."
                        />

                        <x-nb.button type="submit" variant="primary" icon="bi-check-lg" loading-text="Menyimpan...">
                            Simpan Status Issue
                        </x-nb.button>
                    </form>
                </x-nb.card>
            @else
                <x-nb.state
                    variant="unauthorized"
                    title="Mode Read-Only"
                    description="Role Management hanya dapat meninjau detail dan riwayat SEO issue tanpa mengubah status operasional."
                />
            @endcan
        </div>
    </div>
@endsection
