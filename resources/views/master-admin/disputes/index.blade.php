@extends('layouts.master-admin')

@section('title', 'Verification & Disputes')
@section('page_title', 'Companies — Verification & Disputes')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h2 class="h4 fw-bold mb-1">Verifikasi Perusahaan, Sengketa Duplikasi &amp; Klaim Website</h2>
            <p class="small text-muted mb-0">
                Tinjau bukti kewenangan secara manual sebelum menyetujui verifikasi legal, menangguhkan workspace pelanggar, atau memindahkan kepemilikan domain.
            </p>
        </div>
        <x-nb.badge :variant="$pendingCount > 0 ? 'warning' : 'pass'">{{ $pendingCount }} Klaim Menunggu Review</x-nb.badge>
    </div>

    <x-nb.card class="mb-4">
        <form method="GET" action="{{ route('master-admin.disputes.index') }}" class="row g-2 align-items-end">
            <div class="col-6 col-md-4">
                <label class="nb-label">Status Klaim</label>
                <select name="status" class="form-select nb-input">
                    <option value="">Semua Status</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st->value }}" @selected($filters['status'] === $st->value)>{{ $st->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-4">
                <label class="nb-label">Jenis Pengajuan</label>
                <select name="type" class="form-select nb-input">
                    <option value="">Semua Jenis</option>
                    @foreach ($types as $t)
                        <option value="{{ $t->value }}" @selected($filters['type'] === $t->value)>{{ $t->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-4 d-flex gap-2">
                <button type="submit" class="btn-nb btn-nb-primary flex-grow-1">Filter</button>
                <a href="{{ route('master-admin.disputes.index') }}" class="btn-nb">Reset</a>
            </div>
        </form>
    </x-nb.card>

    <x-nb.card title="Daftar Klaim &amp; Sengketa ({{ $claims->total() }})">
        @if ($claims->isEmpty())
            <x-nb.state variant="empty" title="Belum ada pengajuan verifikasi atau sengketa" description="Pengajuan verifikasi perusahaan, sengketa nama PT, atau klaim domain akan muncul di sini." />
        @else
            <x-nb.table>
                <x-slot:head>
                    <tr>
                        <th>ID &amp; Jenis</th>
                        <th>Pemohon</th>
                        <th>Perusahaan / Domain</th>
                        <th>Sinyal Verifikasi</th>
                        <th>Status</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </x-slot:head>
                @foreach ($claims as $claim)
                    <tr>
                        <td class="small">
                            <div class="fw-bold">#{{ $claim->id }} · {{ $claim->claim_type->label() }}</div>
                            <div class="text-muted">{{ $claim->created_at?->format('d M Y H:i') }}</div>
                        </td>
                        <td class="small">
                            <div class="fw-semibold">{{ $claim->requester?->name }}</div>
                            <div class="text-muted">{{ $claim->requester?->email }}</div>
                        </td>
                        <td class="small">
                            <div class="fw-semibold">{{ $claim->claimed_company_name }}</div>
                            @if ($claim->claimed_domain)
                                <code>{{ $claim->claimed_domain }}</code>
                            @endif
                        </td>
                        <td class="small">
                            @if ($claim->duplicate_detected)
                                <x-nb.badge variant="warning">Duplikat Terdeteksi</x-nb.badge>
                            @endif
                            @if ($claim->requester_email_domain_matches)
                                <x-nb.badge variant="pass">Email = Domain</x-nb.badge>
                            @endif
                            @if ($claim->website_technical_verified)
                                <x-nb.badge variant="info">Web Verified</x-nb.badge>
                            @endif
                        </td>
                        <td><x-nb.badge :variant="$claim->status->badgeVariant()">{{ $claim->status->label() }}</x-nb.badge></td>
                        <td class="text-end">
                            <a href="{{ route('master-admin.disputes.show', $claim) }}" class="btn-nb btn-nb-sm btn-nb-primary">Periksa</a>
                        </td>
                    </tr>
                @endforeach
            </x-nb.table>
            <div class="mt-3">{{ $claims->links() }}</div>
        @endif
    </x-nb.card>
@endsection
