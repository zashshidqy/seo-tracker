@extends('layouts.app')

@section('title', 'Verifikasi Perusahaan & Klaim Identitas')
@section('breadcrumb', 'SEO TRACKER / Company Management / Verification & Claims')
@section('page_title', 'Verifikasi Perusahaan & Klaim')

@section('content')
    @php
        $verStatus = $company->effectiveVerificationStatus();
        $isVerifiedRep = (bool) ($membership?->is_verified_representative ?? false);
        $isInitialOwner = (bool) ($membership?->is_initial_workspace_owner ?? false);
    @endphp

    <x-nb.page-header
        title="Verifikasi Identitas Perusahaan &amp; Klaim Kepemilikan"
        description="Memisahkan Workspace, Identitas Legal Perusahaan, Kepemilikan Teknis Website, dan Kewenangan Perwakilan agar nama PT tidak dapat dimonopoli oleh pihak yang tidak berwenang."
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge :variant="$verStatus->badgeVariant()">Status Perusahaan: {{ $verStatus->label() }}</x-nb.badge>
            <x-nb.badge :variant="$isVerifiedRep ? 'pass' : 'neutral'">
                {{ $isVerifiedRep ? 'Verified Legal Representative' : ($isInitialOwner ? 'Initial Workspace Owner (Belum Terverifikasi Legal)' : 'Anggota Workspace') }}
            </x-nb.badge>
        </x-slot:badges>
    </x-nb.page-header>

    @if ($possibleDuplicate)
        <x-nb.alert variant="warning" title="Terdapat Kemungkinan Nama Perusahaan Serupa" class="mb-4">
            Workspace Anda tetap dapat beroperasi secara terisolasi tanpa membuka data pihak lain. Apabila Anda adalah perwakilan sah perusahaan tersebut dan ingin memverifikasi identitas resmi atau menyelesaikan sengketa nama, kirimkan pengajuan verifikasi di bawah ini.
        </x-nb.alert>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <div class="nb-card p-3 h-100">
                <div class="small fw-bold text-uppercase text-muted mb-1">1. Workspace</div>
                <div class="fw-bold">{{ $company->name }}</div>
                <div class="small text-muted">Ruang kerja terisolasi dalam SEO TRACKER. Nama workspace tidak otomatis memberikan hak eksklusif atas nama PT.</div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="nb-card p-3 h-100">
                <div class="small fw-bold text-uppercase text-muted mb-1">2. Identitas Legal Perusahaan</div>
                <div class="fw-bold">{{ $verStatus->label() }}</div>
                <div class="small text-muted">Hanya diverifikasi melalui pemeriksaan Master Admin (berbeda dengan verifikasi email maupun DNS).</div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="nb-card p-3 h-100">
                <div class="small fw-bold text-uppercase text-muted mb-1">3. Kepemilikan Website</div>
                <div class="fw-bold">{{ $company->websites()->count() }} Website Terdaftar</div>
                <div class="small text-muted">Kontrol DNS/Meta Tag membuktikan kontrol teknis domain. Klaim domain yang dipegang tenant lain memerlukan review Master Admin.</div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-lg-6">
            <x-nb.card title="Ajukan Verifikasi Perusahaan / Klaim / Permintaan Akses">
                <form method="POST" action="{{ route('company.verification.store') }}" enctype="multipart/form-data" data-submit-lock>
                    @csrf

                    <div class="mb-3">
                        <label for="claim_type" class="nb-label">Jenis Pengajuan</label>
                        <select id="claim_type" name="claim_type" class="form-select nb-input" required>
                            @foreach ($claimTypes as $ct)
                                <option value="{{ $ct->value }}" @selected(old('claim_type', $prefillType) === $ct->value)>{{ $ct->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="claimed_company_name" class="nb-label">Nama Perusahaan / Workspace</label>
                        <input id="claimed_company_name" type="text" name="claimed_company_name" value="{{ old('claimed_company_name', $company->name) }}" class="form-control nb-input" required>
                    </div>

                    <div class="mb-3">
                        <label for="claimed_domain" class="nb-label">Domain Website Terkait (Wajib untuk Klaim Website)</label>
                        <input id="claimed_domain" type="text" name="claimed_domain" value="{{ old('claimed_domain', $prefillDomain) }}" class="form-control nb-input" placeholder="contoh: perusahaananda.co.id">
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-12 col-sm-6">
                            <label for="legal_entity_name" class="nb-label">Nama Badan Usaha Resmi (Opsional)</label>
                            <input id="legal_entity_name" type="text" name="legal_entity_name" value="{{ old('legal_entity_name', $company->legal_name) }}" class="form-control nb-input" placeholder="PT Contoh Sejahtera Tbk">
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="legal_identifier_type" class="nb-label">Jenis Bukti Identitas (Opsional)</label>
                            <select id="legal_identifier_type" name="legal_identifier_type" class="form-select nb-input">
                                <option value="">Pilih jika melampirkan nomor</option>
                                <option value="nib">NIB / Nomor Induk Berusaha</option>
                                <option value="akta">Nomor Akta / SK Kemenkumham</option>
                                <option value="surat_kuasa">Surat Kuasa / Penunjukan Resmi</option>
                                <option value="domain_email">Email Korporat Resmi Domain</option>
                                <option value="other">Lainnya</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="legal_identifier" class="nb-label">Nomor Referensi Bukti (Disimpan Terhash &amp; Tersamar)</label>
                        <input id="legal_identifier" type="text" name="legal_identifier" class="form-control nb-input" placeholder="Hanya diisi bila diminta untuk verifikasi legal">
                    </div>

                    <div class="mb-3">
                        <label for="evidence_summary" class="nb-label">Penjelasan Kewenangan &amp; Ringkasan Bukti</label>
                        <textarea id="evidence_summary" name="evidence_summary" rows="4" class="form-control nb-input @error('evidence_summary') is-invalid @enderror" required placeholder="Jelaskan jabatan Anda, hubungan dengan domain/perusahaan, dan konteks pengajuan (minimal 15 karakter)...">{{ old('evidence_summary') }}</textarea>
                        @error('evidence_summary')
                            <div class="nb-error-text">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-4">
                        <label for="evidence_document" class="nb-label">Dokumen Pendukung (Opsional — PDF/JPG/PNG maks 5MB, Penyimpanan Privat)</label>
                        <input id="evidence_document" type="file" name="evidence_document" accept=".pdf,.jpg,.jpeg,.png" class="form-control nb-input">
                        <div class="small text-muted mt-1">Hanya dapat diakses oleh Master Admin dan setiap akses dokumen dicatat pada audit log.</div>
                    </div>

                    <button type="submit" class="btn-nb btn-nb-primary" data-loading-text="Mengirim pengajuan...">
                        <i class="bi bi-shield-check" aria-hidden="true"></i> Kirim Pengajuan ke Master Admin
                    </button>
                </form>
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-6">
            <x-nb.card title="Riwayat Pengajuan Perusahaan Anda ({{ $claims->count() }})">
                @if ($claims->isEmpty())
                    <x-nb.state variant="empty" title="Belum ada pengajuan verifikasi atau klaim" description="Kirimkan formulir di samping bila ingin memverifikasi identitas PT atau mengklaim domain yang sudah terdaftar." />
                @else
                    <div class="d-flex flex-column gap-3">
                        @foreach ($claims as $claim)
                            <div class="p-3 border rounded bg-white">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                    <div class="fw-bold small">#{{ $claim->id }} · {{ $claim->claim_type->label() }}</div>
                                    <x-nb.badge :variant="$claim->status->badgeVariant()">{{ $claim->status->label() }}</x-nb.badge>
                                </div>
                                <div class="small text-muted mb-1">
                                    Perusahaan: <strong>{{ $claim->claimed_company_name }}</strong>
                                    @if ($claim->claimed_domain)
                                        &bull; Domain: <code>{{ $claim->claimed_domain }}</code>
                                    @endif
                                </div>
                                <div class="small text-muted">Diajukan: {{ $claim->created_at?->format('d M Y H:i') }}</div>
                                @if ($claim->additional_evidence_requested_note)
                                    <div class="nb-alert nb-alert-warning mt-2 mb-0 py-2 small">
                                        <strong>Permintaan Bukti Tambahan:</strong> {{ $claim->additional_evidence_requested_note }}
                                    </div>
                                @elseif ($claim->review_notes)
                                    <div class="small mt-2 pt-2 border-top">
                                        <strong>Catatan Review:</strong> {{ $claim->review_notes }}
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-nb.card>
        </div>
    </div>
@endsection
