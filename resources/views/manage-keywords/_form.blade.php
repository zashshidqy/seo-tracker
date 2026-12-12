@php
    $isEdit = isset($managedKeyword);
    $desktopConfig = $isEdit ? $managedKeyword->configurationFor(\App\Enums\SerpDevice::Desktop) : null;
    $mobileConfig = $isEdit ? $managedKeyword->configurationFor(\App\Enums\SerpDevice::Mobile) : null;

    $defaultDesktop = old('track_desktop', $isEdit ? ($desktopConfig?->is_active ?? true) : true);
    $defaultMobile = old('track_mobile', $isEdit ? ($mobileConfig?->is_active ?? true) : true);
    $defaultActive = old('is_active', $isEdit ? $managedKeyword->is_active : true);
@endphp

<div class="row g-3">
    <div class="col-12 col-lg-8">
        <x-nb.input
            name="keyword"
            label="Keyword Target"
            :value="old('keyword', $isEdit ? $managedKeyword->keyword : ($prefillKeyword ?? ''))"
            placeholder="Contoh: jasa pasang cctv bekasi"
            helper="Masukkan keyword organik Google yang ingin dipantau secara gratis."
            :required="true"
        />
    </div>

    <div class="col-12 col-lg-4">
        <label class="form-label fw-bold d-block">Status Monitoring</label>
        <div class="border border-2 border-dark p-2 bg-white">
            <input type="hidden" name="is_active" value="0">
            <div class="form-check">
                <input
                    class="form-check-input"
                    type="checkbox"
                    id="is_active"
                    name="is_active"
                    value="1"
                    @checked((bool) $defaultActive)
                >
                <label class="form-check-label fw-semibold" for="is_active">
                    Aktif (tampil di Overview &amp; Pemeriksaan Manual)
                </label>
            </div>
        </div>
        <div class="form-text">Keyword nonaktif tidak dimasukkan ke ringkasan aktif.</div>
    </div>

    <div class="col-12">
        <x-nb.input
            name="target_url"
            label="Target URL Artikel (Opsional)"
            :value="old('target_url', $isEdit ? ($managedKeyword->target_url ?? '') : ($prefillTargetUrl ?? ''))"
            placeholder="https://domainperusahaan.com/artikel-target/"
            helper="Wajib berasal dari domain perusahaan yang diizinkan pada Settings (Allowed Hosts)."
        />
    </div>

    <div class="col-12 col-md-4">
        <label class="form-label fw-bold">Negara &amp; Lokasi</label>
        <input type="text" class="form-control nb-input bg-light" value="Indonesia (Umum) — ID" readonly>
        <div class="form-text">Konfigurasi pencarian Indonesia umum.</div>
    </div>

    <div class="col-12 col-md-4">
        <label class="form-label fw-bold">Bahasa &amp; Batas</label>
        <input type="text" class="form-control nb-input bg-light" value="Indonesian (id) — 30 hasil · Gratis" readonly>
        <div class="form-text">Pemeriksaan manual 1–30 hasil organik tanpa biaya API.</div>
    </div>

    <div class="col-12 col-md-4">
        <label class="form-label fw-bold d-block">Monitoring Perangkat (Terpisah)</label>
        <div class="border border-2 border-dark p-2 bg-white d-flex gap-4">
            <div>
                <input type="hidden" name="track_desktop" value="0">
                <div class="form-check">
                    <input
                        class="form-check-input"
                        type="checkbox"
                        id="track_desktop"
                        name="track_desktop"
                        value="1"
                        @checked((bool) $defaultDesktop)
                    >
                    <label class="form-check-label fw-semibold" for="track_desktop">
                        <i class="bi bi-laptop me-1" aria-hidden="true"></i>Desktop
                    </label>
                </div>
            </div>
            <div>
                <input type="hidden" name="track_mobile" value="0">
                <div class="form-check">
                    <input
                        class="form-check-input"
                        type="checkbox"
                        id="track_mobile"
                        name="track_mobile"
                        value="1"
                        @checked((bool) $defaultMobile)
                    >
                    <label class="form-check-label fw-semibold" for="track_mobile">
                        <i class="bi bi-phone me-1" aria-hidden="true"></i>Mobile
                    </label>
                </div>
            </div>
        </div>
        @error('track_desktop')
            <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        <div class="form-text">Histori observasi Desktop dan Mobile selalu dipisahkan.</div>
    </div>

    <div class="col-12">
        <x-nb.textarea
            name="notes"
            label="Catatan (Opsional)"
            :value="old('notes', $isEdit ? ($managedKeyword->notes ?? '') : '')"
            placeholder="Contoh: Keyword utama halaman layanan."
            rows="3"
        />
    </div>
</div>
