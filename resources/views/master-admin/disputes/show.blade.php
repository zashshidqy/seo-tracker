@extends('layouts.master-admin')

@section('title', 'Review Klaim #'.$claim->id)
@section('page_title', 'Review Verifikasi & Sengketa #'.$claim->id)

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <div class="small text-muted mb-1">
                <a href="{{ route('master-admin.disputes.index') }}" class="text-decoration-underline">Verification &amp; Disputes</a> / #{{ $claim->id }}
            </div>
            <h2 class="h4 fw-bold mb-0 d-flex align-items-center gap-2 flex-wrap">
                <span>#{{ $claim->id }} — {{ $claim->claim_type->label() }}</span>
                <x-nb.badge :variant="$claim->status->badgeVariant()">{{ $claim->status->label() }}</x-nb.badge>
            </h2>
        </div>
        <a href="{{ route('master-admin.disputes.index') }}" class="btn-nb btn-nb-sm">Kembali</a>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-lg-7">
            <x-nb.card title="Detail Pengajuan &amp; Bukti Pemohon" class="mb-3">
                <dl class="nb-kv-list mb-3">
                    <div class="nb-kv-row"><dt>Pemohon</dt><dd><strong>{{ $claim->requester?->name }}</strong> ({{ $claim->requester?->email }})</dd></div>
                    <div class="nb-kv-row"><dt>Workspace Pemohon</dt><dd>{{ $claim->requesterCompany?->name ?? 'Belum ada' }} ({{ $claim->requesterCompany?->effectiveVerificationStatus()?->label() ?? '-' }})</dd></div>
                    <div class="nb-kv-row"><dt>Nama Perusahaan Diklaim</dt><dd class="fw-bold">{{ $claim->claimed_company_name }}</dd></div>
                    @if ($claim->legal_entity_name)
                        <div class="nb-kv-row"><dt>Nama Badan Usaha Resmi</dt><dd>{{ $claim->legal_entity_name }}</dd></div>
                    @endif
                    @if ($claim->claimed_domain)
                        <div class="nb-kv-row"><dt>Domain Diklaim</dt><dd><code>{{ $claim->claimed_domain }}</code></dd></div>
                    @endif
                    @if ($claim->legal_identifier_masked)
                        <div class="nb-kv-row"><dt>ID Legal ({{ strtoupper((string) $claim->legal_identifier_type) }})</dt><dd><code>{{ $claim->legal_identifier_masked }}</code></dd></div>
                    @endif
                    <div class="nb-kv-row"><dt>Sinyal Teknis</dt><dd>
                        Email cocok domain: <strong>{{ $claim->requester_email_domain_matches ? 'Ya' : 'Tidak' }}</strong> &bull;
                        Website verified: <strong>{{ $claim->website_technical_verified ? 'Ya' : 'Tidak' }}</strong> &bull;
                        Duplikasi nama: <strong>{{ $claim->duplicate_detected ? 'Terdeteksi' : 'Tidak' }}</strong>
                    </dd></div>
                </dl>

                <div class="p-3 rounded border bg-light mb-3">
                    <div class="small fw-bold mb-1">Ringkasan Bukti Pemohon:</div>
                    <div class="small">{{ $claim->evidence_summary }}</div>
                </div>

                @if ($claim->evidence_document_path)
                    <a href="{{ route('master-admin.disputes.document', $claim) }}" class="btn-nb btn-nb-sm">
                        <i class="bi bi-file-earmark-lock" aria-hidden="true"></i> Unduh Dokumen Bukti Privat (Tercatat di Audit Log)
                    </a>
                @endif
            </x-nb.card>

            @if ($claim->targetCompany || $claim->targetWebsite)
                <x-nb.card title="Entitas Target Terdeteksi (Internal Master Admin Only)">
                    @if ($claim->targetCompany)
                        <div class="small mb-2">
                            <strong>Workspace Terkait:</strong>
                            <a href="{{ route('master-admin.companies.show', $claim->targetCompany) }}" class="fw-bold text-decoration-underline">{{ $claim->targetCompany->name }}</a>
                            ({{ $claim->targetCompany->effectiveVerificationStatus()->label() }})
                        </div>
                    @endif
                    @if ($claim->targetWebsite)
                        <div class="small">
                            <strong>Website Target:</strong> {{ $claim->targetWebsite->name }} (<code>{{ $claim->targetWebsite->domain }}</code>) —
                            Verifikasi: <x-nb.badge :variant="$claim->targetWebsite->verification_status->badgeVariant()">{{ $claim->targetWebsite->verification_status->label() }}</x-nb.badge>
                        </div>
                    @endif
                </x-nb.card>
            @endif
        </div>

        <div class="col-12 col-lg-5 d-flex flex-column gap-3">
            <x-nb.card title="Keputusan Master Admin (Wajib Alasan &amp; Audit Log)">
                <form method="POST" action="{{ route('master-admin.disputes.approve', $claim) }}" class="mb-3 pb-3 border-bottom">
                    @csrf
                    <label class="nb-label">Setujui Klaim &amp; Verifikasi Legal</label>
                    <input type="text" name="reason" class="form-control nb-input mb-2" required minlength="5" placeholder="Alasan persetujuan (misal: NIB & domain korporat valid)">
                    <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm w-100">Setujui Klaim</button>
                </form>

                <form method="POST" action="{{ route('master-admin.disputes.request-evidence', $claim) }}" class="mb-3 pb-3 border-bottom">
                    @csrf
                    <label class="nb-label">Minta Bukti Tambahan</label>
                    <input type="text" name="reason" class="form-control nb-input mb-2" required minlength="10" placeholder="Jelaskan dokumen tambahan yang diperlukan...">
                    <button type="submit" class="btn-nb btn-nb-sm w-100">Minta Bukti Tambahan</button>
                </form>

                <form method="POST" action="{{ route('master-admin.disputes.reject', $claim) }}">
                    @csrf
                    <label class="nb-label">Tolak Klaim</label>
                    <input type="text" name="reason" class="form-control nb-input mb-2" required minlength="5" placeholder="Alasan penolakan klaim...">
                    <button type="submit" class="btn-nb btn-nb-danger btn-nb-sm w-100">Tolak Klaim</button>
                </form>
            </x-nb.card>

            @if ($claim->claim_type === \App\Enums\ClaimType::WebsiteClaim && $claim->targetWebsite && $claim->requesterCompany)
                <x-nb.card title="Ownership Transfer Website (Transaksional)">
                    <p class="small text-muted mb-2">
                        Memindahkan domain <code>{{ $claim->targetWebsite->domain }}</code> ke <strong>{{ $claim->requesterCompany->name }}</strong>. User, subscription, dan data historis tenant sebelumnya TIDAK dicampur dan TIDAK dihapus.
                    </p>
                    <form method="POST" action="{{ route('master-admin.disputes.transfer-ownership', $claim) }}">
                        @csrf
                        <input type="hidden" name="recipient_company_id" value="{{ $claim->requesterCompany->id }}">
                        <input type="text" name="reason" class="form-control nb-input mb-2" required minlength="5" placeholder="Alasan resmi ownership transfer...">
                        <div class="form-check mb-2">
                            <input id="confirm_transfer" type="checkbox" name="confirm_transfer" value="1" class="form-check-input nb-checkbox" required>
                            <label for="confirm_transfer" class="form-check-label small fw-semibold">Saya mengonfirmasi bukti kepemilikan domain valid untuk penerima ini.</label>
                        </div>
                        <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm w-100">Jalankan Ownership Transfer</button>
                    </form>
                </x-nb.card>
            @endif

            @if ($claim->targetCompany && ! $claim->targetCompany->isSuspended())
                <x-nb.card title="Tangguhkan Workspace Pelanggar">
                    <form method="POST" action="{{ route('master-admin.disputes.suspend-workspace', $claim) }}">
                        @csrf
                        <input type="hidden" name="company_id" value="{{ $claim->targetCompany->id }}">
                        <input type="text" name="reason" class="form-control nb-input mb-2" required minlength="5" placeholder="Alasan penangguhan workspace {{ $claim->targetCompany->name }}...">
                        <button type="submit" class="btn-nb btn-nb-danger btn-nb-sm w-100">Suspend {{ $claim->targetCompany->name }}</button>
                    </form>
                </x-nb.card>
            @endif
        </div>
    </div>

    <x-nb.card title="Audit Trail Keputusan &amp; Akses Dokumen ({{ $claim->auditLogs->count() }})">
        <x-nb.table>
            <x-slot:head>
                <tr><th>Waktu</th><th>Aktor</th><th>Aksi</th><th>Transisi Status</th><th>Alasan</th></tr>
            </x-slot:head>
            @foreach ($claim->auditLogs as $entry)
                <tr>
                    <td class="small text-nowrap">{{ $entry->created_at?->format('d M Y H:i:s') }}</td>
                    <td class="small fw-semibold">{{ $entry->actor?->name ?? 'System' }}</td>
                    <td class="small"><code>{{ $entry->action }}</code></td>
                    <td class="small">{{ $entry->previous_status ?: '-' }} &rarr; <strong>{{ $entry->new_status ?: '-' }}</strong></td>
                    <td class="small">{{ $entry->reason }}</td>
                </tr>
            @endforeach
        </x-nb.table>
    </x-nb.card>
@endsection
