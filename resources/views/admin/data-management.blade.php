@extends('layouts.app')

@section('title', 'Data Management')
@section('breadcrumb', 'SEO TRACKER / Configuration / Data Management')
@section('page_title', 'Data Management')

@section('content')
    @php
        $seoChecker = $summary['seo_checker'];
        $auditHistory = $summary['audit_history'];
        $seoIssues = $summary['seo_issues'];
        $recentLogs = $summary['recent_logs'];
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $oldFeature = old('feature');
    @endphp

    <x-nb.page-header
        title="Data Management (Khusus Administrator)"
        description="Kelola reset data secara terisolasi untuk modul SEO Checker, Audit History, dan SEO Issues dengan mekanisme arsip soft delete, transaksi database, konfirmasi email Admin, dan pencatatan audit log."
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge variant="warning" icon="bi-shield-lock-fill">Admin Only</x-nb.badge>
            <x-nb.badge variant="info" icon="bi-archive-fill">Soft Delete (Dapat Dipulihkan di DB)</x-nb.badge>
        </x-slot:badges>
    </x-nb.page-header>

    <x-nb.alert variant="info" title="Data yang Dilindungi (Tidak Akan Pernah Terhapus)" class="mb-4">
        Tindakan reset di halaman ini <strong>tidak pernah menghapus</strong> data Artikel WordPress, Yoast Focus Keyphrase, koneksi &amp; token Google Search Console, konfigurasi Gemini AI, AI Usage &amp; Credits, akun pengguna, role, Settings, Queue/Scheduler, maupun data Ranking Monitor.
    </x-nb.alert>

    @if ($errors->any())
        <x-nb.alert variant="fail" title="Konfirmasi Reset Ditolak" class="mb-4">
            <ul class="mb-0 ps-3 small">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-nb.alert>
    @endif

    <div class="row g-4 mb-4">
        {{-- 1. SEO Checker Reset Card --}}
        <div class="col-12 col-lg-4">
            <x-nb.card title="1. SEO Checker" subtitle="Hasil pemeriksaan & skor audit on-page" class="h-100">
                <x-slot:headerActions>
                    <x-nb.badge variant="neutral">{{ number_format($seoChecker['audits_count']) }} audit</x-nb.badge>
                </x-slot:headerActions>

                <dl class="nb-kv-list mb-3">
                    <div class="nb-kv-row">
                        <dt>Snapshot Audit Aktif</dt>
                        <dd class="fw-bold tabular-nums">{{ number_format($seoChecker['audits_count']) }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Detail Rule Checks</dt>
                        <dd class="fw-bold tabular-nums">{{ number_format($seoChecker['checks_count']) }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>SEO Issues Terkait</dt>
                        <dd class="fw-bold tabular-nums">{{ number_format($seoChecker['linked_issues_count']) }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Rentang Data</dt>
                        <dd>{{ $seoChecker['date_range'] ?? 'Belum ada data' }}</dd>
                    </div>
                </dl>

                <p class="small text-muted mb-3">
                    Mereset seluruh snapshot hasil pemeriksaan <strong>SEO Checker</strong> beserta SEO Issues yang terikat pada snapshot tersebut (menggunakan soft delete). Daftar artikel WordPress dan Focus Keyphrase Yoast tetap utuh.
                </p>

                <div class="mt-auto">
                    <button
                        type="button"
                        class="btn-nb btn-nb-danger btn-nb-sm w-100"
                        data-bs-toggle="modal"
                        data-bs-target="#resetModalSeoChecker"
                        @disabled($seoChecker['audits_count'] === 0)
                    >
                        <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                        Reset Data SEO Checker
                    </button>
                </div>
            </x-nb.card>
        </div>

        {{-- 2. Audit History Reset Card --}}
        <div class="col-12 col-lg-4">
            <x-nb.card title="2. Audit History" subtitle="Snapshot historis perbandingan audit" class="h-100">
                <x-slot:headerActions>
                    <x-nb.badge variant="neutral">{{ number_format($auditHistory['older_snapshots_count']) }} historis</x-nb.badge>
                </x-slot:headerActions>

                <dl class="nb-kv-list mb-3">
                    <div class="nb-kv-row">
                        <dt>Snapshot Historis Lama</dt>
                        <dd class="fw-bold tabular-nums">{{ number_format($auditHistory['older_snapshots_count']) }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Audit Terbaru (Dipertahankan)</dt>
                        <dd class="fw-bold tabular-nums">{{ number_format($auditHistory['latest_preserved_count']) }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Total Seluruh Snapshot</dt>
                        <dd class="fw-bold tabular-nums">{{ number_format($auditHistory['all_snapshots_count']) }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Rentang Historis</dt>
                        <dd>{{ $auditHistory['older_date_range'] ?? ($auditHistory['all_date_range'] ?? 'Belum ada data') }}</dd>
                    </div>
                </dl>

                <p class="small text-muted mb-3">
                    Menghapus riwayat snapshot perbandingan lama agar data tetap bersih. Secara default, <strong>1 hasil audit terbaru per artikel tetap dipertahankan</strong>, dan data artikel WordPress tidak pernah terhapus.
                </p>

                <div class="mt-auto">
                    <button
                        type="button"
                        class="btn-nb btn-nb-danger btn-nb-sm w-100"
                        data-bs-toggle="modal"
                        data-bs-target="#resetModalAuditHistory"
                        @disabled($auditHistory['all_snapshots_count'] === 0)
                    >
                        <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                        Reset Data Audit History
                    </button>
                </div>
            </x-nb.card>
        </div>

        {{-- 3. SEO Issues Reset Card --}}
        <div class="col-12 col-lg-4">
            <x-nb.card title="3. SEO Issues" subtitle="Temuan masalah & status tindak lanjut" class="h-100">
                <x-slot:headerActions>
                    <x-nb.badge variant="neutral">{{ number_format($seoIssues['issues_count']) }} issue</x-nb.badge>
                </x-slot:headerActions>

                <dl class="nb-kv-list mb-3">
                    <div class="nb-kv-row">
                        <dt>Total SEO Issues Aktif</dt>
                        <dd class="fw-bold tabular-nums">{{ number_format($seoIssues['issues_count']) }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Open / In Progress</dt>
                        <dd class="fw-bold tabular-nums">{{ number_format($seoIssues['open_issues_count']) }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Riwayat Transisi Status</dt>
                        <dd class="fw-bold tabular-nums">{{ number_format($seoIssues['histories_count']) }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Dampak ke Audit</dt>
                        <dd class="text-success fw-semibold">Snapshot audit tetap utuh</dd>
                    </div>
                </dl>

                <p class="small text-muted mb-3">
                    Mereset seluruh daftar <strong>SEO Issues</strong> aktif (soft delete) tanpa menghapus snapshot audit maupun hasil pemeriksaan rule pada SEO Checker &amp; Audit History.
                </p>

                <div class="mt-auto">
                    <button
                        type="button"
                        class="btn-nb btn-nb-danger btn-nb-sm w-100"
                        data-bs-toggle="modal"
                        data-bs-target="#resetModalSeoIssues"
                        @disabled($seoIssues['issues_count'] === 0)
                    >
                        <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                        Reset Data SEO Issues
                    </button>
                </div>
            </x-nb.card>
        </div>
    </div>

    {{-- Recent Admin Data Reset Audit Log --}}
    <x-nb.table caption="Riwayat audit log operasi reset data oleh Administrator">
        <x-slot:toolbar>
            <div class="fw-bold">Audit Log Reset Data Terbaru</div>
            <span class="nb-badge nb-badge-neutral">{{ $recentLogs->count() }} catatan</span>
        </x-slot:toolbar>

        <x-slot:mobileCards>
            @forelse ($recentLogs as $log)
                @php
                    $meta = is_array($log->metadata) ? $log->metadata : [];
                    $isOk = ($meta['status'] ?? '') === 'completed';
                @endphp
                <div class="nb-mobile-card-item">
                    <div class="nb-card-item-head">
                        <div class="nb-mobile-card-title">{{ $meta['feature_label'] ?? ($meta['feature'] ?? $log->action) }}</div>
                        <x-nb.badge :variant="$isOk ? 'pass' : 'fail'">{{ $isOk ? 'Berhasil' : 'Gagal' }}</x-nb.badge>
                    </div>
                    <div class="nb-mobile-card-meta">
                        <span>Admin: <strong class="text-dark">{{ $meta['admin_email'] ?? ($log->user?->email ?? '—') }}</strong></span>
                        <span>Terdampak: <strong class="text-dark tabular-nums">{{ number_format((int) ($meta['affected_total'] ?? 0)) }}</strong></span>
                    </div>
                    <div class="nb-mobile-card-meta">
                        <span>Cakupan: <code>{{ $meta['scope'] ?? 'default' }}</code></span>
                        <span>{{ $log->created_at?->timezone($tz)->format('d M Y H:i') }}</span>
                    </div>
                </div>
            @empty
                <x-nb.state variant="empty" icon="bi-journal-check" title="Belum ada riwayat reset data" description="Setiap operasi reset oleh Administrator akan tercatat otomatis di sini." />
            @endforelse
        </x-slot:mobileCards>

        <x-slot:head>
            <tr>
                <th scope="col">Waktu ({{ $tz }})</th>
                <th scope="col">Administrator</th>
                <th scope="col">Fitur &amp; Cakupan</th>
                <th scope="col" class="text-end">Terdampak</th>
                <th scope="col">Status</th>
            </tr>
        </x-slot:head>

        @forelse ($recentLogs as $log)
            @php
                $meta = is_array($log->metadata) ? $log->metadata : [];
                $isOk = ($meta['status'] ?? '') === 'completed';
            @endphp
            <tr>
                <td class="small text-nowrap tabular-nums">{{ $log->created_at?->timezone($tz)->format('d M Y H:i:s') }}</td>
                <td class="small">
                    <div class="fw-semibold">{{ $log->user?->name ?? 'Admin #'.($meta['admin_id'] ?? '?') }}</div>
                    <div class="text-muted">{{ $meta['admin_email'] ?? ($log->user?->email ?? '—') }}</div>
                </td>
                <td class="small">
                    <div class="fw-bold">{{ $meta['feature_label'] ?? ($meta['feature'] ?? '—') }}</div>
                    <div class="text-muted">Cakupan: <code>{{ $meta['scope'] ?? 'default' }}</code></div>
                </td>
                <td class="text-end small tabular-nums">
                    <span class="fw-bold">{{ number_format((int) ($meta['affected_total'] ?? 0)) }}</span>
                    <div class="text-muted">
                        {{ number_format((int) ($meta['affected_audits'] ?? 0)) }} audit &middot;
                        {{ number_format((int) ($meta['affected_issues'] ?? 0)) }} issue
                    </div>
                </td>
                <td class="text-nowrap">
                    <x-nb.badge :variant="$isOk ? 'pass' : 'fail'">{{ $isOk ? 'Berhasil' : 'Gagal' }}</x-nb.badge>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="5" class="text-center text-muted py-4 small">
                    Belum ada riwayat operasi reset data.
                </td>
            </tr>
        @endforelse
    </x-nb.table>

    {{-- Modal 1: Konfirmasi Reset SEO Checker --}}
    <x-nb.modal
        id="resetModalSeoChecker"
        title="Konfirmasi Reset Data"
        variant="danger"
        :data-auto-open="$oldFeature === 'seo_checker' && $errors->any() ? '1' : '0'"
    >
        <form id="resetFormSeoChecker" method="POST" action="{{ route('admin.data-management.reset') }}" data-submit-lock>
            @csrf
            <input type="hidden" name="feature" value="seo_checker">
            <input type="hidden" name="scope" value="default">

            <p class="small mb-3">
                Tindakan ini akan menghapus data sesuai cakupan yang dipilih dan tidak dapat dibatalkan melalui halaman ini.
            </p>

            <div class="p-3 mb-3 border border-2 border-dark rounded bg-light small">
                <dl class="nb-kv-list">
                    <div class="nb-kv-row">
                        <dt>Fitur</dt>
                        <dd class="fw-bold">SEO Checker</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Jumlah Terdampak</dt>
                        <dd class="fw-bold tabular-nums">
                            {{ number_format($seoChecker['audits_count']) }} snapshot audit &amp; {{ number_format($seoChecker['linked_issues_count']) }} SEO issues terkait
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Cakupan Reset</dt>
                        <dd>Seluruh hasil audit SEO Checker aktif (soft delete)</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Konsekuensi</dt>
                        <dd>Daftar SEO Checker, Audit History, ringkasan audit pada Dashboard &amp; Reports akan kosong hingga audit baru dijalankan. Artikel WordPress, Yoast, GSC, AI &amp; Users tetap aman.</dd>
                    </div>
                </dl>
            </div>

            <div class="mb-2">
                <label for="confirm_email_seo_checker" class="nb-label">
                    Masukkan email akun Admin Anda untuk melanjutkan <span class="text-danger">*</span>
                </label>
                <input
                    type="email"
                    id="confirm_email_seo_checker"
                    name="confirm_email"
                    class="form-control nb-input {{ $oldFeature === 'seo_checker' && $errors->has('confirm_email') ? 'is-invalid' : '' }}"
                    placeholder="Masukkan email Admin yang sedang login"
                    value="{{ $oldFeature === 'seo_checker' ? old('confirm_email') : '' }}"
                    autocomplete="off"
                    required
                >
                @if ($oldFeature === 'seo_checker')
                    @error('confirm_email')
                        <div class="nb-error-text" role="alert">{{ $message }}</div>
                    @enderror
                @endif
            </div>
        </form>

        <x-slot:footer>
            <button type="button" class="btn-nb btn-nb-sm" data-bs-dismiss="modal">Batal</button>
            <button type="submit" form="resetFormSeoChecker" class="btn-nb btn-nb-danger btn-nb-sm" data-loading-text="Memproses Reset...">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                Konfirmasi Reset
            </button>
        </x-slot:footer>
    </x-nb.modal>

    {{-- Modal 2: Konfirmasi Reset Audit History --}}
    <x-nb.modal
        id="resetModalAuditHistory"
        title="Konfirmasi Reset Data"
        variant="danger"
        :data-auto-open="$oldFeature === 'audit_history' && $errors->any() ? '1' : '0'"
    >
        <form id="resetFormAuditHistory" method="POST" action="{{ route('admin.data-management.reset') }}" data-submit-lock>
            @csrf
            <input type="hidden" name="feature" value="audit_history">

            <p class="small mb-3">
                Tindakan ini akan menghapus data sesuai cakupan yang dipilih dan tidak dapat dibatalkan melalui halaman ini.
            </p>

            <div class="mb-3">
                <label for="audit_history_scope" class="nb-label">Pilih Cakupan Reset Audit History</label>
                <select id="audit_history_scope" name="scope" class="form-select nb-select">
                    <option value="older_snapshots" @selected(old('scope', 'older_snapshots') === 'older_snapshots')>
                        Hanya Snapshot Historis Lama ({{ number_format($auditHistory['older_snapshots_count']) }} audit — pertahankan {{ number_format($auditHistory['latest_preserved_count']) }} audit terbaru per artikel)
                    </option>
                    <option value="all_snapshots" @selected(old('scope') === 'all_snapshots')>
                        Seluruh Riwayat Snapshot Audit ({{ number_format($auditHistory['all_snapshots_count']) }} audit — termasuk snapshot terbaru)
                    </option>
                </select>
            </div>

            <div class="p-3 mb-3 border border-2 border-dark rounded bg-light small">
                <dl class="nb-kv-list">
                    <div class="nb-kv-row">
                        <dt>Fitur</dt>
                        <dd class="fw-bold">Audit History</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Jumlah Record</dt>
                        <dd class="fw-bold tabular-nums">
                            {{ number_format($auditHistory['older_snapshots_count']) }} historis lama / {{ number_format($auditHistory['all_snapshots_count']) }} total snapshot
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Rentang Data</dt>
                        <dd>{{ $auditHistory['all_date_range'] ?? 'Belum ada data' }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Dampak</dt>
                        <dd>Perbandingan snapshot lama di Audit History dan tren historis pada Reports akan berkurang sesuai cakupan. Data artikel WordPress tidak akan pernah terhapus.</dd>
                    </div>
                </dl>
            </div>

            <div class="mb-2">
                <label for="confirm_email_audit_history" class="nb-label">
                    Masukkan email akun Admin Anda untuk melanjutkan <span class="text-danger">*</span>
                </label>
                <input
                    type="email"
                    id="confirm_email_audit_history"
                    name="confirm_email"
                    class="form-control nb-input {{ $oldFeature === 'audit_history' && $errors->has('confirm_email') ? 'is-invalid' : '' }}"
                    placeholder="Masukkan email Admin yang sedang login"
                    value="{{ $oldFeature === 'audit_history' ? old('confirm_email') : '' }}"
                    autocomplete="off"
                    required
                >
                @if ($oldFeature === 'audit_history')
                    @error('confirm_email')
                        <div class="nb-error-text" role="alert">{{ $message }}</div>
                    @enderror
                @endif
            </div>
        </form>

        <x-slot:footer>
            <button type="button" class="btn-nb btn-nb-sm" data-bs-dismiss="modal">Batal</button>
            <button type="submit" form="resetFormAuditHistory" class="btn-nb btn-nb-danger btn-nb-sm" data-loading-text="Memproses Reset...">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                Konfirmasi Reset
            </button>
        </x-slot:footer>
    </x-nb.modal>

    {{-- Modal 3: Konfirmasi Reset SEO Issues --}}
    <x-nb.modal
        id="resetModalSeoIssues"
        title="Konfirmasi Reset Data"
        variant="danger"
        :data-auto-open="$oldFeature === 'seo_issues' && $errors->any() ? '1' : '0'"
    >
        <form id="resetFormSeoIssues" method="POST" action="{{ route('admin.data-management.reset') }}" data-submit-lock>
            @csrf
            <input type="hidden" name="feature" value="seo_issues">
            <input type="hidden" name="scope" value="default">

            <p class="small mb-3">
                Tindakan ini akan menghapus data sesuai cakupan yang dipilih dan tidak dapat dibatalkan melalui halaman ini.
            </p>

            <div class="p-3 mb-3 border border-2 border-dark rounded bg-light small">
                <dl class="nb-kv-list">
                    <div class="nb-kv-row">
                        <dt>Fitur</dt>
                        <dd class="fw-bold">SEO Issues</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Jumlah Issue</dt>
                        <dd class="fw-bold tabular-nums">{{ number_format($seoIssues['issues_count']) }} issue aktif ({{ number_format($seoIssues['open_issues_count']) }} open/in progress)</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Cakupan Data</dt>
                        <dd>Seluruh record SEO Issues aktif (soft delete)</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Dampak ke Audit</dt>
                        <dd>Snapshot audit &amp; skor pada SEO Checker maupun Audit History tetap tersimpan utuh. Hanya daftar SEO Issues yang direset.</dd>
                    </div>
                </dl>
            </div>

            <div class="mb-2">
                <label for="confirm_email_seo_issues" class="nb-label">
                    Masukkan email akun Admin Anda untuk melanjutkan <span class="text-danger">*</span>
                </label>
                <input
                    type="email"
                    id="confirm_email_seo_issues"
                    name="confirm_email"
                    class="form-control nb-input {{ $oldFeature === 'seo_issues' && $errors->has('confirm_email') ? 'is-invalid' : '' }}"
                    placeholder="Masukkan email Admin yang sedang login"
                    value="{{ $oldFeature === 'seo_issues' ? old('confirm_email') : '' }}"
                    autocomplete="off"
                    required
                >
                @if ($oldFeature === 'seo_issues')
                    @error('confirm_email')
                        <div class="nb-error-text" role="alert">{{ $message }}</div>
                    @enderror
                @endif
            </div>
        </form>

        <x-slot:footer>
            <button type="button" class="btn-nb btn-nb-sm" data-bs-dismiss="modal">Batal</button>
            <button type="submit" form="resetFormSeoIssues" class="btn-nb btn-nb-danger btn-nb-sm" data-loading-text="Memproses Reset...">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                Konfirmasi Reset
            </button>
        </x-slot:footer>
    </x-nb.modal>
@endsection
