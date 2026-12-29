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
    <x-nb.page-header
        :title="$issue->title"
        :description="'Rule: '.$issue->issue_key.' — '.($issue->audit?->article?->title ?: $issue->audit?->article?->normalized_url)"
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge :variant="$sevVariant">{{ $issue->severity?->label() }}</x-nb.badge>
            <x-nb.badge :variant="$statusVariant">{{ $issue->status?->label() }}</x-nb.badge>
        </x-slot:badges>

        <x-slot:actions>
            <x-nb.button :href="route('seo-issues.index')" size="sm" icon="bi-arrow-left">Daftar Issues</x-nb.button>
            <x-nb.button :href="route('audits.show', $issue->audit_id)" size="sm" variant="support" icon="bi-search">
                Snapshot Audit #{{ $issue->audit_id }}
            </x-nb.button>
        </x-slot:actions>
    </x-nb.page-header>

    <div class="row g-4">
        <div class="col-12 col-lg-7 d-flex flex-column gap-4">
            <x-nb.card title="Ringkasan Masalah & Panduan Perbaikan" :accent="true">
                <dl class="nb-kv-list">
                    <div class="nb-kv-row">
                        <dt>Nama Masalah</dt>
                        <dd class="fw-bold">{{ $explanation['name'] }} — {{ $issue->title }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Tingkat Prioritas</dt>
                        <dd>
                            <x-nb.badge :variant="$sevVariant">{{ $priorityLabel }}</x-nb.badge>
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Halaman Terdampak</dt>
                        <dd>
                            <div class="fw-bold">{{ $issue->audit?->article?->title ?: 'Tanpa Judul' }}</div>
                            <div class="small text-muted text-break">{{ $issue->audit?->article?->normalized_url }}</div>
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Penjelasan</dt>
                        <dd>
                            <div>{{ $explanation['explanation'] }}</div>
                            @if ($issue->description)
                                <div class="small text-muted mt-1">{{ $issue->description }}</div>
                            @endif
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Dampak</dt>
                        <dd>{{ $explanation['impact'] }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Cara Memperbaiki</dt>
                        <dd class="fw-semibold">{{ $issue->recommendation ?: $explanation['how_to_fix'] }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Contoh</dt>
                        <dd class="small text-muted">{{ $explanation['example'] }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Status Perbaikan</dt>
                        <dd>
                            <x-nb.badge :variant="$statusVariant">{{ $issue->status?->label() }}</x-nb.badge>
                            <span class="small text-muted ms-1">({{ $issue->resolved_at?->format('d M Y H:i') ?? 'Belum selesai' }})</span>
                        </dd>
                    </div>
                </dl>

                <details class="small text-muted mt-3 pt-2 border-top border-dark">
                    <summary class="fw-semibold">Detail Teknis (Untuk Tim Developer / SEO)</summary>
                    <div class="mt-1">Kode Rule: <code>{{ $issue->issue_key }}</code> &middot; Snapshot Audit: #{{ $issue->audit_id }}</div>
                </details>
            </x-nb.card>

            <x-nb.table caption="Riwayat perubahan status SEO issue">
                <x-slot:toolbar>
                    <div class="fw-bold">Riwayat Perubahan Status ({{ $issue->histories->count() }})</div>
                </x-slot:toolbar>

                <x-slot:mobileCards>
                    @forelse ($issue->histories as $history)
                        <div class="nb-mobile-card-item">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <span class="fw-bold small">{{ $history->user?->name ?? 'Sistem' }}</span>
                                <span class="small text-muted tabular-nums">{{ $history->created_at?->format('d M Y H:i') }}</span>
                            </div>
                            <div class="small">
                                <span class="fw-semibold">{{ $history->old_status?->label() ?? '—' }}</span>
                                →
                                <span class="fw-bold">{{ $history->new_status?->label() }}</span>
                            </div>
                            @if ($history->note)
                                <div class="small text-muted">{{ $history->note }}</div>
                            @endif
                        </div>
                    @empty
                        <x-nb.state variant="empty" title="Belum ada perubahan status" description="Perubahan status issue oleh Admin atau SEO Staff akan tercatat di sini secara permanen." />
                    @endforelse
                </x-slot:mobileCards>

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
