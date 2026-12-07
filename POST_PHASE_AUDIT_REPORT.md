# POST-PHASE AUDIT & STABILIZATION REPORT — SEO TRACKER

**Tanggal Audit:** 7 Desember 2026  
**Branch Aktif:** `fix/post-phase-stabilization` (dibuat dari `main` `151dfb4`)  
**Stack:** Laravel 13.45.0 | PHP 8.3.16 | MySQL 8.4.3 | Blade + Bootstrap 5.3 + Custom Neobrutalism CSS + Chart.js | Vite 7.3.8  

---

## 1. Ringkasan Empat Masalah

| # | Area | Masalah yang Dilaporkan | Status |
|---|---|---|---|
| 1 | Reports | `ErrorException: Undefined array key "scope"` pada `ReportDataService.php:62` | **FIXED & TESTED** |
| 2 | Queue Processing | Pekerjaan masuk antrean (`jobs`) tetapi tidak berjalan / tertahan di `queued` | **FIXED & TESTED** |
| 3 | Sidebar Navigation | Membuka **Audit History** ikut mengaktifkan menu **SEO Checker** (kuning) | **FIXED & TESTED** |
| 4 | GSC Performance | Bug filter/chart dan layout rusak (terutama saat halaman menampilkan data & pagination) | **FIXED & TESTED** |

---

## 2. Analisis Penyebab Aktual & Solusi

### Issue 1 — Reports Page Error (`Undefined array key "scope"`)
- **Penyebab Aktual:** Pada `app/Services/Reports/ReportDataService.php:61-62`, ekspresi ternary mengevaluasi `in_array((string) ($filters['scope'] ?? 'combined'), self::VALID_SCOPES, true)` yang bernilai `true` ketika `$filters` tidak memiliki key `'scope'`, lalu cabang `true` mengakses `(string) $filters['scope']` tanpa fallback sehingga memicu `Undefined array key "scope"` saat `/reports` dibuka tanpa parameter query. Selain itu, aturan `after_or_equal:start_date` pada `ReportFilterRequest` juga berjalan meskipun `start_date` kosong.
- **Solusi:**
  - Menetapkan `ReportDataService::DEFAULT_SCOPE = 'combined'` dan menormalisasi `$rawScope` secara aman sebelum validasi whitelist.
  - Menambahkan `ReportFilterRequest::normalizedFilters()` agar controller dan service selalu menerima struktur filter kanonik yang sama, serta validasi `after_or_equal:start_date` secara kondisional saat `start_date` terisi.

### Issue 2 — Queue Processing
- **Penyebab Aktual (Bukti Database & Kode):**
  1. Pada tabel `jobs` MySQL terdapat 8 job (`RunSeoAuditJob` & `SyncGscPerformanceJob`) dengan `attempts = 0` dan `reserved_at = NULL` karena `QUEUE_CONNECTION=database` membutuhkan proses worker aktif (`php artisan queue:work`) yang tidak otomatis dijalankan oleh Laragon/Windows.
  2. `config/queue.php` menetapkan `database.retry_after = 90`, lebih kecil dari `$timeout` `ImportSitemapJob` (`120s`) dan `SyncGscPerformanceJob` (`180s`), berisiko double execution; `after_commit` masih `false`.
  3. Ketiga job (`RunSeoAuditJob`, `SyncGscPerformanceJob`, `ImportSitemapJob`) belum memiliki hook `failed()` dan `$failOnTimeout = true`, sehingga kegagalan worker membuat record `audits`/`gsc_sync_runs` tertahan selamanya pada `queued`/`running`.
  4. `SeoAuditService::requestAudit()` dan `GscSyncService::requestSync()` belum mencegah duplicate dispatch (terbukti `article_id = 39` ter-antre 4 kali berturut-turut).
  5. Halaman detail audit tidak menampilkan loading panel atau polling status untuk status `queued`/`running`.
- **Solusi:**
  - Menaikkan default `database.retry_after` menjadi `240` detik (`> max job timeout 180s`) dan mengaktifkan `after_commit = true`.
  - Menambahkan `$failOnTimeout = true`, `$maxExceptions = 3`, guard status terminal, serta hook `failed(?Throwable)` pada ketiga job agar status akhir selalu jelas (`completed`/`partial`/`blocked`/`failed`).
  - Menambahkan deduplikasi pending dispatch pada `SeoAuditService` dan `GscSyncService`, serta `->onQueue(...)->afterCommit()` pada seluruh dispatch.
  - Menambahkan endpoint JSON status (`GET /audits/{audit}/status`, `GET /google/sync-runs/{syncRun}/status`), bounded frontend poller (maks. 30 kali tiap 4 detik, berhenti saat terminal) di `resources/js/app.js`, serta panduan perintah `queue:work` Laragon di `/operations`.
  - **Tidak ada antrean pengguna yang dihapus/flush dan job tetap berjalan via queue (tidak diubah menjadi synchronous).**

### Issue 3 — Sidebar Active State Bug
- **Penyebab Aktual:** Pada `resources/views/partials/sidebar.blade.php`, menu **SEO Checker** menggunakan wildcard `request()->routeIs('audits.*')` yang tumpang tindih dengan menu **Audit History** (`request()->routeIs('audits.compare')`). Saat `/audits/compare` dibuka, kedua kondisi bernilai `true`.
- **Solusi:** Mengganti seluruh wildcard yang berpotensi tumpang tindih di `sidebar.blade.php` dengan peta `$navActive` berbasis nama route eksplisit yang saling eksklusif (`audits.index`/`audits.show` untuk **SEO Checker**, `audits.compare` khusus **Audit History**, dan rute eksplisit untuk seluruh 12 item menu).

### Issue 4 — GSC Performance Page Audit (UI + Backend)
- **Penyebab Aktual (Bukti Kode & Data Live 52 Baris):**
  1. `AppServiceProvider::boot()` belum memanggil `Paginator::useBootstrapFive()`, sehingga saat data GSC melebihi 20 baris (`52` baris aktual → 3 halaman), `{{ $rows->links() }}` merender pagination bawaan Tailwind dengan ikon `<svg>` berukuran sangat besar yang merusak layout halaman.
  2. `neobrutalism.css` tidak mendefinisikan `.nb-select` (yang dipakai di dropdown filter), tidak memiliki flex layout pada `.nb-table-toolbar`, tidak membungkus `.nb-pagination .pagination`, dan `.nb-content` belum membatasi `min-width: 0`.
  3. Kartu grafik pada `performance/index.blade.php` menggunakan `<x-slot:actions>` padahal `components/nb/card.blade.php` menggunakan `<x-slot:headerActions>`; halaman juga kehilangan `@section('breadcrumb')` dan memakai kelas `nb-badge-danger` / `variant="success"` yang tidak terpetakan di `badge.blade.php`.
  4. `GscPerformanceQueryService` memfilter tanggal dengan kesamaan persis (`where('start_date', $startDate)`) sehingga rentang tanggal di dalam periode sync mengembalikan kosong; belum mendukung filter `device`, belum menampilkan data `completed` terakhir ketika ada sync baru di antrean (`pending_run`), dan tidak menampilkan grafik aktual bila baru preset `page`/`query`/`device`/`country` yang disinkronkan.
- **Solusi:**
  - Memanggil `Paginator::useBootstrapFive()` di `AppServiceProvider::boot()`.
  - Memperbaiki CSS responsif (`.nb-select`, `.nb-table-toolbar`, `.nb-chart-box`, `.nb-preset-tabs`, `.nb-url-cell`, `.nb-content`, `.nb-pagination`, alias badge `success`/`danger`) dan `components/nb/badge.blade.php`.
  - Memperbaiki `GscPerformanceQueryService` (matching tanggal overlap + filter per tanggal pada `DailyOverview`, filter `device`, pencarian case-insensitive lintas dimensi, `pending_run` non-blocking, serta payload grafik Chart.js aktual: line chart harian atau Top-10 bar chart dari baris DB aktual).
  - Memperbaiki `GscPerformanceController` (validasi format & urutan `start_date <= end_date`, filter `device`) serta merapikan UI `performance/index.blade.php`, `performance/sync-runs.blade.php`, dan `resources/js/app.js` untuk desktop, tablet, dan mobile tanpa overflow.

---

## 3. Daftar File yang Berubah

- **Issue 1 (Reports):**
  - `app/Services/Reports/ReportDataService.php`
  - `app/Http/Requests/Reports/ReportFilterRequest.php`
  - `app/Http/Controllers/ReportController.php`
  - `tests/Feature/ReportingAndOperationsTest.php`
- **Issue 2 (Queue Processing):**
  - `config/queue.php`
  - `app/Jobs/RunSeoAuditJob.php`
  - `app/Jobs/SyncGscPerformanceJob.php`
  - `app/Jobs/ImportSitemapJob.php`
  - `app/Services/Seo/SeoAuditService.php`
  - `app/Services/Google/SearchConsole/GscSyncService.php`
  - `app/Http/Controllers/ArticleController.php`
  - `app/Http/Controllers/AuditController.php`
  - `app/Http/Controllers/GscPerformanceController.php`
  - `routes/web.php`
  - `resources/js/app.js`
  - `resources/views/audits/show.blade.php`
  - `resources/views/operations/index.blade.php`
  - `resources/views/performance/index.blade.php`
  - `tests/Feature/QueueProcessingTest.php`
- **Issue 3 (Sidebar Active State):**
  - `resources/views/partials/sidebar.blade.php`
  - `tests/Feature/UiShellTest.php`
- **Issue 4 (GSC Performance Page):**
  - `app/Providers/AppServiceProvider.php`
  - `app/Http/Controllers/GscPerformanceController.php`
  - `app/Services/Google/SearchConsole/GscPerformanceQueryService.php`
  - `resources/css/neobrutalism.css`
  - `resources/js/app.js`
  - `resources/views/components/nb/badge.blade.php`
  - `resources/views/performance/index.blade.php`
  - `resources/views/performance/sync-runs.blade.php`
  - `tests/Feature/GscSyncAndPerformanceTest.php`
- **Dokumentasi:**
  - `PROJECT_STATUS.md`
  - `CHANGELOG.md`
  - `POST_PHASE_AUDIT_REPORT.md`

---

## 4. Hasil Pengujian (Full Regression)

| Pemeriksaan | Perintah | Hasil |
|---|---|---|
| Full Automated Test Suite | `php artisan test` | **PASS — 110 passed (885 assertions)** dalam `6.64s` |
| Code Style Check | `php vendor/bin/pint --test` | **PASS** — `{"tool":"pint","result":"passed"}` |
| Production Frontend Build | `npm run build` | **PASS** — Vite 7.3.8 (`1.24s`) |
| Git Whitespace & Conflict Check | `git diff --check` | **PASS** — 0 error |

---

## 5. Daftar Commit (`fix/post-phase-stabilization`)

1. `d358dac` — `fix(reports): handle missing report scope`
2. `9c0391f` — `fix(queue): resolve queued job processing`
3. `ea3f1f8` — `fix(navigation): correct sidebar active route matching`
4. `8ee56dc` — `fix(gsc): repair performance page layout and functionality`
5. *(Commit dokumentasi)* — `docs(maintenance): record post-phase audit results`

---

## 6. Known Issues & Catatan Operasional Lokal (Windows + Laragon)

1. **Queue Worker Lokal:** Pada Windows + Laragon, worker tidak berjalan otomatis sebagai daemon sistem. Jalankan di Laragon Terminal pada direktori proyek agar antrean pada tabel `jobs` (termasuk 8 job yang sudah ada di DB lokal Anda) langsung diproses:
   ```powershell
   php artisan queue:work database --queue=default --tries=3 --timeout=180 --sleep=3
   ```
   Atau untuk memproses antrean tertunda sekali jalan:
   ```powershell
   php artisan queue:work database --queue=default --stop-when-empty
   ```
2. **Grafik Tren Harian GSC:** Saat ini database lokal baru memiliki hasil sync untuk preset `Page Performance` (`52` baris). Grafik Top-10 bar chart sudah langsung tampil dari data aktual tersebut; jalankan sync preset **Daily Overview (Date)** bila ingin menampilkan grafik garis tren harian.

---

## 7. Status Branch & Working Tree

- **Branch aktif:** `fix/post-phase-stabilization` (belum di-push ke `origin` — menunggu persetujuan Anda).
- **Working tree:** Bersih setelah commit dokumentasi.
