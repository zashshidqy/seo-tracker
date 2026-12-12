@php
    $prefillKeywordId = old('managed_keyword_id', $selectedKeywordId ?? $activeKeywords->first()?->id);
    $prefillDevice = old('device', $defaultDevice ?? 'desktop');
    $prefillStatus = old('status', 'found');
    $prefillCheckedAt = old('checked_at', now(config('app.timezone'))->format('Y-m-d\TH:i'));
    $oldResults = old('results', [['position' => '', 'url' => $defaultTargetUrl ?? '', 'title' => '']]);
    if (! is_array($oldResults) || $oldResults === []) {
        $oldResults = [['position' => '', 'url' => $defaultTargetUrl ?? '', 'title' => '']];
    }
    $redirectTo = $redirectTo ?? 'history';
@endphp

<form method="POST" action="{{ route('serp-ranking.checks.store') }}" data-submit-lock>
    @csrf
    <input type="hidden" name="redirect_to" value="{{ $redirectTo }}">

    <div class="row g-3">
        @if (! empty($lockedKeyword))
            <input type="hidden" name="managed_keyword_id" value="{{ $lockedKeyword->id }}">
            <div class="col-12 col-md-4">
                <label class="form-label fw-bold">Keyword</label>
                <input type="text" class="form-control nb-input bg-light" value="{{ $lockedKeyword->keyword }}" readonly>
            </div>
        @else
            <div class="col-12 col-md-4">
                <label for="managed_keyword_id" class="form-label fw-bold">Keyword <span class="text-danger">*</span></label>
                <select id="managed_keyword_id" name="managed_keyword_id" class="form-select nb-input" required>
                    <option value="">-- Pilih Keyword --</option>
                    @foreach ($activeKeywords as $kwOption)
                        <option value="{{ $kwOption->id }}" @selected((int) $prefillKeywordId === $kwOption->id)>
                            {{ $kwOption->keyword }}
                        </option>
                    @endforeach
                </select>
                @error('managed_keyword_id')
                    <div class="text-danger small mt-1">{{ $message }}</div>
                @enderror
            </div>
        @endif

        <div class="col-6 col-md-3">
            <label for="manualSerpDevice" class="form-label fw-bold">Perangkat <span class="text-danger">*</span></label>
            <select id="manualSerpDevice" name="device" class="form-select nb-input" required>
                <option value="desktop" @selected($prefillDevice === 'desktop')>Desktop (Browser Desktop)</option>
                <option value="mobile" @selected($prefillDevice === 'mobile')>Mobile (Browser Mobile)</option>
            </select>
            @error('device')
                <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-6 col-md-3">
            <label for="manualSerpCheckedAt" class="form-label fw-bold">Tanggal &amp; Waktu</label>
            <input
                id="manualSerpCheckedAt"
                type="datetime-local"
                name="checked_at"
                value="{{ $prefillCheckedAt }}"
                class="form-control nb-input"
            >
            @error('checked_at')
                <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12 col-md-2">
            <label for="manualSerpStatus" class="form-label fw-bold">Status <span class="text-danger">*</span></label>
            <select id="manualSerpStatus" name="status" class="form-select nb-input" required>
                <option value="found" @selected($prefillStatus === 'found')>Ditemukan (#1–#30)</option>
                <option value="not_found_within_limit" @selected($prefillStatus === 'not_found_within_limit')>30+ (30 hasil diperiksa)</option>
                <option value="incomplete_check" @selected($prefillStatus === 'incomplete_check')>Belum diperiksa lengkap</option>
                <option value="failed" @selected($prefillStatus === 'failed')>Gagal diperiksa</option>
            </select>
            @error('status')
                <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
        </div>
    </div>

    <div class="small text-muted mt-2">
        <i class="bi bi-funnel me-1" aria-hidden="true"></i>
        <strong>Aturan Organic Ranking:</strong> Hitung hanya hasil organik standar (#1–#30). Abaikan iklan/Sponsored, People Also Ask, Knowledge Panel, Local Pack/Maps, Carousel, dan AI Overview.
    </div>

    <div id="manualSerpFoundSection" class="mt-3 pt-3 border-top">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div>
                <div class="fw-bold small">URL Website Perusahaan yang Ditemukan (Posisi Organik 1–30)</div>
                <div class="small text-muted">Jika beberapa URL perusahaan muncul pada 30 hasil organik, catat semuanya; posisi terkecil otomatis menjadi ranking terbaik domain.</div>
            </div>
            <button type="button" id="addManualSerpUrlRow" class="btn-nb btn-nb-sm">
                <i class="bi bi-plus-lg" aria-hidden="true"></i>
                Tambah URL Lain
            </button>
        </div>

        <div id="manualSerpUrlRows" class="d-flex flex-column gap-2">
            @foreach ($oldResults as $idx => $res)
                <div class="row g-2 align-items-start border border-2 border-dark p-2 bg-light" data-serp-url-row>
                    <div class="col-4 col-md-2">
                        <label class="form-label small fw-bold mb-1">Posisi (1–30)</label>
                        <input
                            type="number"
                            min="1"
                            max="30"
                            step="1"
                            name="results[{{ $idx }}][position]"
                            value="{{ $res['position'] ?? '' }}"
                            class="form-control nb-input"
                            placeholder="1..30"
                        >
                        @error("results.{$idx}.position")
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-8 col-md-5">
                        <label class="form-label small fw-bold mb-1">URL Ditemukan</label>
                        <input
                            type="url"
                            name="results[{{ $idx }}][url]"
                            value="{{ $res['url'] ?? '' }}"
                            class="form-control nb-input"
                            placeholder="https://domainperusahaan.com/artikel/"
                        >
                        @error("results.{$idx}.url")
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-10 col-md-4">
                        <label class="form-label small fw-bold mb-1">Judul Hasil (Opsional)</label>
                        <input
                            type="text"
                            name="results[{{ $idx }}][title]"
                            value="{{ $res['title'] ?? '' }}"
                            class="form-control nb-input"
                            placeholder="Judul tampil di Google..."
                        >
                    </div>
                    <div class="col-2 col-md-1 d-flex align-items-end justify-content-end pt-md-4">
                        <button type="button" class="btn-nb btn-nb-sm btn-nb-danger" data-remove-serp-url-row title="Hapus baris URL" aria-label="Hapus baris URL">
                            <i class="bi bi-trash" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
            @endforeach
        </div>

        <template id="manualSerpUrlRowTemplate">
            <div class="row g-2 align-items-start border border-2 border-dark p-2 bg-light" data-serp-url-row>
                <div class="col-4 col-md-2">
                    <label class="form-label small fw-bold mb-1">Posisi (1–30)</label>
                    <input type="number" min="1" max="30" step="1" name="results[__INDEX__][position]" class="form-control nb-input" placeholder="1..30">
                </div>
                <div class="col-8 col-md-5">
                    <label class="form-label small fw-bold mb-1">URL Ditemukan</label>
                    <input type="url" name="results[__INDEX__][url]" class="form-control nb-input" placeholder="https://domainperusahaan.com/artikel/">
                </div>
                <div class="col-10 col-md-4">
                    <label class="form-label small fw-bold mb-1">Judul Hasil (Opsional)</label>
                    <input type="text" name="results[__INDEX__][title]" class="form-control nb-input" placeholder="Judul tampil di Google...">
                </div>
                <div class="col-2 col-md-1 d-flex align-items-end justify-content-end pt-md-4">
                    <button type="button" class="btn-nb btn-nb-sm btn-nb-danger" data-remove-serp-url-row title="Hapus baris URL" aria-label="Hapus baris URL">
                        <i class="bi bi-trash" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
        </template>
    </div>

    <div class="mt-3">
        <label for="manualSerpNotes" class="form-label fw-bold small">Catatan Observasi (Opsional)</label>
        <textarea
            id="manualSerpNotes"
            name="notes"
            rows="2"
            class="form-control nb-input"
            placeholder="Contoh: Diperiksa via mode penyamaran (incognito) di browser Desktop tanpa login."
        >{{ old('notes') }}</textarea>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 pt-3 border-top">
        <span class="small text-muted">
            <i class="bi bi-shield-check me-1" aria-hidden="true"></i>
            Tersimpan sebagai <strong>Hasil Observasi Manual</strong> (tidak menimpa histori sebelumnya, 100% gratis).
        </span>
        <x-nb.button type="submit" variant="primary" icon="bi-check2-circle" loading-text="Menyimpan...">
            Simpan Hasil Observasi Manual
        </x-nb.button>
    </div>
</form>
