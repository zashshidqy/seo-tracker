# Changelog

Seluruh perubahan penting pada aplikasi **SEO TRACKER** dicatat di dokumen ini.  
Format mengikuti standar [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) dengan kategori `Added`, `Changed`, `Fixed`, `Removed`, dan `Security`.

*(Catatan: Riwayat paket spesifikasi baseline dokumentasi v1.0 berada di `docs/CHANGELOG.md`.)*

---

## [Unreleased]

### Added
- **Multi-Website GSC-Only Platform, Verification Wizard, Keyword Automation & SaaS Foundation (`feat/simple-gsc-website-connection`):**
  - **Queue Loading Feedback & Sidebar Scroll Preservation:** Pelacakan antrean `background_job_runs` (`JobProgressTracker`, `GET /jobs/status`, status bar persisten lintas halaman dengan spinner & progress aktual) dan pelestarian posisi scroll sidebar desktop via `#nbSidebarScroll` + `sessionStorage`.
  - **SEO Checker Staff-Friendly & Yoast Optionality:** Katalog penjelasan ramah Staff untuk seluruh 21 rule (`SeoIssueExplanationCatalog`) dengan dampak, solusi, contoh, panduan severity, label *"Tidak dapat diperiksa"* tanpa mengubah rumus SEO Score, serta penghapusan ketergantungan wajib Yoast pada System Health & audit.
  - **Simplified Website Connection & 4-Step Verification Wizard:** CRUD multi-website terisolasi (`websites`, `website_user`, `app:backfill-default-website --dry-run`), verifikasi kepemilikan resmi Google (HTML Meta Tag di `<head>` sebagai opsi utama URL-prefix, DNS TXT untuk Domain Property, HTML File + download, pengecekan GA/GTM jujur tanpa auto-verify), serta `GenericWebsiteConnector` SSRF-safe untuk website non-WordPress.
  - **Google Search Console Service Account & CSV Fallback:** `GoogleServiceAccountService` (JWT RS256 server-to-server `webmasters.readonly`, penyimpanan JSON terenkripsi di server, uji akses API nyata tanpa popup OAuth berulang), OAuth 2.0 tetap aktif sebagai alternatif, serta `GscCsvImportService` 2-tahap (pratinjau → konfirmasi import, deduplikasi, label manual CSV).
  - **Automatic Keyword Inventory & GSC-Only Competitor Management:** Otomatisasi pengisian Keyword Inventory dari `GscSyncService`, overview tren aktual (`Meningkat`/`Menurun` vs sync sebelumnya), preset periode `1W/1M/3M/6M/1Y/Kustom`, AJAX search, Global Website Selector (otomatis tampil saat >1 website), manajemen kompetitor manual CRUD, dan perbandingan antar-properti GSC milik sendiri tanpa klaim ranking kompetitor palsu.
  - **Subscription Foundation & Password-Protected Admin Reset:** Fondasi paket, trial, Internal Mode vs Commercial Mode, pemisahan entitlement dari RBAC, `NullPaymentGateway`, serta peningkatan Admin Data Reset wajib verifikasi password (`Hash::check`) dengan `$dontFlash`.
  - **Testing & QA:** Suite pengujian otomatis meningkat menjadi **214 passed (2,659 assertions)**, Pint lulus, Vite build sukses, serta audit responsif 14 viewport (`320px`–`1920px`) bebas overflow/error.

### Changed
- **Internship Report Core Scope (`refactor/internship-report-scope`):**
  - Menambahkan mekanisme feature flag non-destruktif di `config/seo.php` (`SEO_FEATURE_KEYWORD_MONITOR`, `SEO_FEATURE_ARTICLE_PERFORMANCE`, `SEO_FEATURE_AI_ASSISTANT` — seluruhnya default `false`) beserta middleware `EnsureFeatureEnabled` (`feature` alias di `bootstrap/app.php`).
  - Menonaktifkan sementara akses rute, navigasi sidebar (desktop & mobile), quick actions Dashboard, tautan detail artikel/audit, referensi UI GSC Performance, dan jadwal mingguan `app:dispatch-keyword-monitor-sync` untuk **Keyword Monitor**, **Article Performance**, serta **AI SEO Assistant / AI Usage / AI Admin** tanpa menghapus source code, migration, atau data database.
  - Mempertahankan penuh seluruh modul inti PRD v1.0 (Dashboard, Article Management + WordPress/Yoast Focus Keyphrase, SEO Checker, Audit History, SEO Issues, GSC Performance, Reports, Google Connection, Settings, User Management, Operations, dan Profil Saya).
  - Menambahkan regression test `InternshipReportScopeTest` dan memperbarui `UiShellTest`; seluruh **151 tests (1,720 assertions)** lulus.

### Added
- **Feature Module — AI SEO Assistant & AI Credits Dashboard (`feat/ai-seo-assistant`):**
  - Konfigurasi `config/ai.php` & placeholder `.env.example` (`GEMINI_API_KEY`, `GEMINI_MODEL`, `AI_FEATURE_ENABLED=false`, `AI_DATA_SHARING_APPROVED=false`, `AI_MAX_REQUESTS_PER_USER_PER_DAY=5`, `AI_MAX_INPUT_CHARS=8000`, `AI_MAX_OUTPUT_TOKENS=800`, `AI_TIMEOUT_SECONDS=30`).
  - 2 migrasi baru pada MySQL 8.4 (`Batch 3`): `ai_seo_analyses`, `ai_daily_quotas`, dan `ai_user_quota_overrides`, beserta Enums (`AiRequestType`, `AiAnalysisStatus`), Models (`AiSeoAnalysis`, `AiDailyQuota`, `AiUserQuotaOverride`), dan `AiSeoAnalysisPolicy`.
  - Integrasi Google Gemini REST API (`GeminiClient` dengan header `x-goog-api-key`, structured JSON `responseSchema`, `usageMetadata` nullable, bounded retry khusus transient 5xx/timeout, tanpa retry pada 400/401/403/404/429).
  - Pipeline konten & rekomendasi (`AiInputSanitizer` tanpa HTML mentah, redaksi token/email, batas 8.000 karakter, GSC query opt-in OFF secara default; `GeminiPromptBuilder`; `GeminiResponseParser` dengan panjang karakter SEO Title/Meta Description dihitung deterministik oleh Laravel `mb_strlen()`; `GeminiSeoAssistantService` dengan privacy gate, cache 24 jam 0 kredit, dan isolasi penuh dari SEO Score internal).
  - Sistem kuota & dashboard (`AiQuotaService` dengan reservasi atomik `DB::transaction` + `lockForUpdate` tahan request paralel & reset harian `Asia/Jakarta`; `AiUsageService`; `AiSeoAssistantController`; `AiUsageController`; view Neobrutalism `/ai-seo-assistant`, `/ai-usage` dengan pemisahan **Internal AI Credits** vs **Gemini Provider Usage** + link Google AI Studio, dan `/ai-usage/admin` untuk governance & custom quota per user; tombol Copy & Chart.js harian; entry point di sidebar & detail audit).
  - 11 unit & feature regression tests baru (`AiServicesUnitTest`, `AiSeoAssistantAndCreditsTest`, + perluasan `UiShellTest`), meningkatkan total cakupan menjadi **123 tests (1,035 assertions)**.
- **PHASE 10 — Reporting (PDF & Excel Formula-Safe), Scheduled Sync & Operations Monitor (`feat/reporting`):**
  - Menambahkan dependensi `barryvdh/laravel-dompdf` (^3.1) dan `phpoffice/phpspreadsheet` (^5.12) beserta keputusan arsitektur `DEC-010` di `docs/DECISIONS.md`.
  - `SpreadsheetCellSanitizer` untuk menetralkan payload formula injection (`=`, `+`, `-`, `@`, `\t`, `\r`) dan `ExcelReportExporter` dengan `DataType::TYPE_STRING` eksplisit untuk sel teks; `PdfReportExporter` dengan `isRemoteEnabled = false` (SSRF-safe) dan template `reports/pdf.blade.php` bertimestamp serta disclaimer skor internal.
  - `ReportDataService`, `ReportFilterRequest`, `ReportController` (`/reports`, `/reports/export/pdf`, `/reports/export/excel`), view `reports/index.blade.php`, pencatatan `report.exported` pada `ActivityLogger`, serta aktivasi menu **Reports** di sidebar.
  - `DispatchScheduledGscSyncCommand` (`app:dispatch-gsc-sync`) yang hanya men-dispatch queued job (tanpa HTTP inline + proteksi duplikasi run aktif) dan terjadwal harian `02:30` di `routes/console.php`.
  - `OperationsMonitorController` dan `operations/index.blade.php` khusus `admin` untuk memantau pending/failed jobs (dengan redaksi pola token/secret pada cuplikan error serta aksi Retry/Hapus) dan audit trail `activity_logs`, plus menu **Operations** di sidebar admin.
  - 4 feature & security tests baru (`ReportingAndOperationsTest` mencakup `TC-026`, formula injection, scheduler dispatch, dan admin-only operations monitor), meningkatkan cakupan menjadi **99 tests (700 assertions)**.
- **PHASE 9 — GSC Search Analytics Sync & Performance Dashboard (`feat/gsc-dashboard`):**
  - `GscDimensionPreset` (6 preset dimensi: `daily_overview`, `page_performance`, `query_performance`, `device_performance`, `country_performance`, `page_by_device`) dan `GscSearchAnalyticsClient` menggunakan field resmi `type` (bukan `searchType`), pagination `startRow`, bounded exponential backoff untuk transient `429`/`5xx`/network, serta fail-fast tanpa retry pada `401`/`403`/`4xx`.
  - `GscSyncService` dan `SyncGscPerformanceJob` (`$tries = 3`, `$backoff = [15, 45, 90]`) untuk sinkronisasi idempoten berbasis `upsert` pada logical unique key tanpa duplikasi baris dan penanganan jujur untuk respons kosong (`rows_received = 0`).
  - `GscPerformanceQueryService` dengan isolasi ketat per `connection_id` + `property_hash` + `report_type` + `dimension_schema`, perhitungan Aggregate CTR dari `total_clicks / total_impressions`, impression-weighted average position, 8 explicit dashboard states (`disconnected`, `no_property`, `never_synced`, `syncing`, `sync_failed`, `empty`, `partial`, `available`), dan seri tren harian untuk `Chart.js`.
  - `GscPerformanceController`, `TriggerGscSyncRequest`, route `/performance`, `POST /google/sync`, `/google/sync-runs`, integrasi `chart.js` di `resources/js/app.js`, view Neobrutalism `performance/index` & `performance/sync-runs`, serta aktivasi menu **GSC Performance** di sidebar.
  - 9 feature & security tests baru (`GscSyncAndPerformanceTest` mencakup `TC-019`–`TC-023`, pagination `startRow`, RBAC, dan chart/empty states), meningkatkan cakupan menjadi **93 tests (612 assertions)**.
- **PHASE 8 — Google OAuth 2.0 & GSC Property Selection (`feat/gsc-integration`):**
  - `GoogleOAuthService` (`webmasters.readonly` scope, cryptographic single-use `state`, server-side code exchange, automatic token refresh, best-effort token revoke).
  - `GscSitesClient` (`GET /webmasters/v3/sites` menyimpan `siteUrl` verbatim, menyaring `siteUnverifiedUser`, serta `testPropertyAccess()` menggunakan parameter resmi `type: web` tanpa `searchType` deprecated).
  - `GscConnectionService`, `GoogleConnectionController`, `SelectGscPropertyRequest`, dan route admin-only `/google/connection`, `/google/connect`, `/google/callback`, `/google/properties`, `/google/test`, `/google/disconnect` (dengan pembersihan token lokal saat disconnect).
  - Halaman Neobrutalism `google/connection` lengkap dengan panduan setup Google Cloud OAuth dan aktivasi menu **Google Connection** di sidebar; mencatat keputusan `DEC-009` di `docs/DECISIONS.md`.
  - 4 feature & security tests baru (`GoogleOAuthConnectionTest` via `Http::fake()`), meningkatkan cakupan menjadi **84 tests (550 assertions)**.
- **PHASE 7 — SEO Issues Workflow & Audit History Comparison (`feat/seo-issues`):**
  - `SeoIssueService`, `SeoIssueController`, dan `UpdateSeoIssueStatusRequest` untuk alur status `open` / `in_progress` / `resolved` / `ignored`, pencatatan append-only ke `seo_issue_histories`, logging ke `ActivityLogger`, serta menjaga snapshot `audits` tetap immutable.
  - `AuditComparisonService` dan `AuditController::compare` (`GET /audits/compare`) untuk membandingkan 2 snapshot audit per artikel (delta score, delta coverage, diff per rule membaik/menurun/berubah, dan peringatan perbedaan `scoring_version`).
  - View Neobrutalism `seo-issues/index`, `seo-issues/show` (mode read-only untuk Management), `audits/compare`, serta aktivasi menu **SEO Issues** dan **Audit History** di sidebar.
  - 3 feature tests baru (`SeoIssuesAndComparisonTest`), meningkatkan cakupan menjadi **80 tests (496 assertions)**.
- **PHASE 6 — SEO Rule Engine, Scoring & Audit Snapshot (`feat/seo-audit`):**
  - 21 modular SEO rule classes (`app/Services/Seo/Rules/`) terbagi dalam 6 kategori dengan total bobot baseline tepat 100 poin (Metadata 25, Content Structure 20, Keyword Optimization 15, Image Optimization 10, Link Optimization 10, Technical SEO 20).
  - `RuleRegistry` (isolasi exception rule sebagai `CheckStatus::Error`, bukan `Fail`) dan `SeoScoringService` (`coverage_pct`, `seo_score`, label `Provisional / Parsial` bila coverage `< 80%`, mengecualikan `NotApplicable` dan `Error` dari denominator).
  - `SeoAuditService` & `RunSeoAuditJob` untuk eksekusi audit via queue atau sync, menyimpan snapshot `audits`, `audit_checks`, dan `seo_issues` secara atomik dalam DB transaction tanpa menimpa snapshot historis.
  - `AuditController`, route `/articles/{article}/audits`, `/audits`, `/audits/{audit}`, view Neobrutalism detail snapshot (breakdown kategori, 21 check details, issues, disclaimer skor internal), serta tombol Audit di daftar artikel dan aktivasi menu **SEO Checker** di sidebar.
  - 8 unit & feature tests baru (`SeoRuleEngineTest`, `SeoAuditFlowTest`), meningkatkan cakupan menjadi **77 tests (468 assertions)**.
- **PHASE 5 — Secure HTTP Crawler & HTML Parser (`feat/seo-crawler`):**
  - `IpSafetyClassifier` untuk klasifikasi ketat IPv4 dan IPv6 (menolak private, loopback, link-local, CGNAT `100.64.0.0/10`, cloud metadata `169.254.169.254` / `fd00:ec2::254`, multicast, reserved, serta IPv4-mapped IPv6 `::ffff:127.0.0.1`).
  - `DnsResolverInterface`, `NativeDnsResolver`, `ValidatedDestination`, dan `DestinationValidator` untuk validasi berlapis URL → allowlist → DNS → seluruh IP publik.
  - `RobotsPolicyService` (RFC 9309 longest-match `Allow`/`Disallow`, wildcard `*`, anchor `$`) dan `SafeHttpFetcher` (menonaktifkan auto-redirect, validasi tiap hop redirect, IP pinning `CURLOPT_RESOLVE`, batas ukuran respons, timeout aman, validasi `Content-Type` HTML/XHTML, dan pencatatan `X-Robots-Tag`).
  - `HtmlDocumentParser` & `ParsedHtmlDocument` yang toleran terhadap variasi theme/plugin WordPress (title, meta description, canonical, OG, robots, heading hierarchy, main content heuristic + confidence, deteksi gambar dekoratif vs informatif, serta klasifikasi internal/external links).
  - 11 unit & security tests baru (`IpSafetyClassifierTest`, `RobotsPolicyTest`, `HtmlDocumentParserTest`, `SafeHttpCrawlerTest`), meningkatkan cakupan menjadi **69 tests (417 assertions)**.
- **PHASE 4 — Article Management, CSV/Sitemap Import, Settings & Users (`feat/article-management`):**
  - `UrlNormalizer` (normalisasi konservatif tanpa menghapus query parameter; menolak userinfo, skema non-HTTP(S), dan port selain 80/443) dan `DomainAllowlistService` (exact host & wildcard boundary; menolak spoofing domain, `localhost`, dan IP literal).
  - CRUD Artikel (`ArticleController`, `ArticleService`, Form Requests, views Neobrutalism) dengan filter pencarian/sumber/status, paginasi, deduplikasi via `normalized_url_hash`, dan arsip artikel khusus `admin`.
  - `CsvArticleImporter` (validasi allowlist, deduplikasi batch & DB, ringkasan `imported`/`skipped_duplicate`/`invalid` beserta detail nomor baris error).
  - `SitemapParser`, `SitemapImporter`, dan `ImportSitemapJob` yang mendukung `sitemapindex` + `urlset`, proteksi XXE (`<!DOCTYPE`/`<!ENTITY`), batas ukuran/kedalaman/jumlah URL, filter non-artikel WordPress, serta validasi redirect per-hop.
  - Pengaturan Aplikasi admin-only (`SettingController`, `ApplicationSettingsService`) untuk domain allowlist, sitemap URL, dan batas crawl; serta User Management admin-only (`UserController`, cegah nonaktif diri sendiri) dengan logging ke `ActivityLogger`.
  - 12 unit, feature, dan security tests baru (`UrlAndSitemapTest`, `ArticleManagementTest`, `AdminManagementTest`), meningkatkan cakupan menjadi **58 tests (328 assertions)**.
- **PHASE 3 — UI Shell & Reusable Components (`feat/ui-shell`):**
  - 11 komponen Blade Neobrutalism reusable di `resources/views/components/nb/`: `card`, `metric-card`, `button`, `badge`, `alert`, `table`, `input`, `select`, `textarea`, `modal`, dan `state` (`empty`, `loading`, `error`, `partial`, `unauthorized`).
  - Perluasan CSS Neobrutalism (`resources/css/neobrutalism.css`) untuk modal konfirmasi, pagination Bootstrap 5, skeleton loading, state panels, dan grid severity responsif.
  - `App\Services\Dashboard\DashboardSummaryService` untuk merangkum data nyata artikel, audit snapshot, open issues per severity, dan status/metrik GSC secara jujur (agregasi CTR dari `total clicks / total impressions`, weighted position, tanpa metrik palsu).
  - Status badge GSC dinamis pada topbar via View Composer di `AppServiceProvider`, serta halaman error `404` dan `500` bergaya Neobrutalism aman.
  - 6 feature test baru (`tests/Feature/UiShellTest.php`), meningkatkan cakupan menjadi **46 tests (243 assertions)**.
- **PHASE 2 — Database Schema & Authorization (`feat/database-authorization`):**
  - 10 migrasi inti pada MySQL 8.4 (`articles` dengan `normalized_url_hash CHAR(64) UNIQUE`, `audits`, `audit_checks` dengan unique `(audit_id, check_key)`, `seo_issues`, `seo_issue_histories`, `gsc_connections`, `gsc_sync_runs`, `gsc_performance_rows` dengan `property_hash CHAR(64)` dan logical unique key tanpa `sync_run_id`, `activity_logs`, `application_settings`).
  - 9 domain Enums (`ArticleSource`, `AuditStatus` termasuk `blocked`, `CheckCategory`, `CheckStatus`, `IssueSeverity`, `IssueStatus`, `SyncStatus`, `GscReportType`, `GscDataState`).
  - 10 Eloquent Models beserta relasi penuh, casting tanggal `YYYY-MM-DD` pada model GSC, enkripsi & `$hidden` pada `GscConnection.encrypted_token`, serta service `ActivityLogger` dengan redaksi metadata sensitif dan hashing IP.
  - 7 Authorization Policies (`ArticlePolicy`, `AuditPolicy`, `SeoIssuePolicy`, `GscConnectionPolicy`, `UserPolicy`, `ApplicationSettingPolicy`, `ActivityLogPolicy`) dan 5 Gates terdaftar di `AppServiceProvider`.
  - 7 Model Factories sintetis (`.example.test`) dan `ApplicationSettingSeeder` (idempotent, tanpa data perusahaan palsu).
  - 16 pengujian baru (`DomainEnumsTest`, `DatabaseSchemaTest`, `AuthorizationPolicyTest`), sehingga total menjadi **40 tests (204 assertions)**.
- Fondasi aplikasi **Laravel 13.45.0** pada workspace proyek (`PHP 8.3+`, `MySQL 8.4+`).
- Konfigurasi terstruktur aplikasi: `config/seo.php`, konfigurasi placeholder Google OAuth (`webmasters.readonly`) di `config/services.php`, dan `.env.example` dengan placeholder aman.
- Enum `App\Enums\UserRole` (`admin`, `seo_staff`, `management`), kolom `role` dan `is_active` pada tabel `users`, factory states, local-only demo seeder, dan command CLI `php artisan app:create-user`.
- Autentikasi internal berbasis session (`GET/POST /login`, `POST /logout`), halaman profil & ubah password (`GET /profile`, `PUT /profile/password`), dan halaman dashboard awal (`GET /dashboard`) dengan pemisahan tegas antara GSC Performance (*Belum Terhubung*) dan Internal SEO Audit (*Empty State*).
- Middleware otorisasi server-side `EnsureUserIsActive` (`active`) dan `EnsureUserHasRole` (`role`), serta halaman error `403`.
- Fondasi UI Neobrutalism terkontrol berbasis Bootstrap 5.3, Bootstrap Icons, `@fontsource/plus-jakarta-sans`, dan `resources/css/neobrutalism.css` yang dibundel dengan Vite 7.
- Test suite awal PHPUnit 12 (24 tests, 82 assertions) mencakup unit test `UserRole`, feature test autentikasi, akun nonaktif, rate limiting login, role middleware, konfigurasi, command `app:create-user`, serta proteksi `DatabaseSeeder`.
- Dokumentasi repository dan standar Git: `README.md`, `CONTRIBUTING.md`, `CHANGELOG.md`, `PROJECT_STATUS.md`, `PROJECT_DISCOVERY_REPORT.md`, `GIT_SETUP_REPORT.md`, `docs/OPEN_ITEMS.md`, dan `docs/DECISIONS.md`.

### Fixed
- **Post-Phase Audit & Stabilization (`fix/post-phase-stabilization`):**
  - **WordPress Article Titles (`fix(articles)`):** Memperbaiki seluruh artikel impor sitemap yang tersimpan dengan `title = NULL` dengan menambahkan `ArticleTitleResolver` (prioritas: WordPress REST API `title.rendered` → HTML `<title>` → Open Graph `og:title` → `<h1>`, decode HTML entities & strip tags, tanpa fallback slug/URL), mengintegrasikannya pada `SitemapImporter`, `ArticleService::create()`, dan `SeoAuditService::execute()`, serta menambahkan mekanisme backfill non-destruktif (`ArticleTitleBackfillService`, CLI `php artisan app:backfill-article-titles`, tombol UI `Ambil Judul Kosong` di `/articles`) dan 4 regression tests (`ArticleTitleResolutionTest`).
  - **SEO Crawler Redirects (`fix(seo-crawler)`):** Memperbaiki self-inflicted redirect loop (`MAX_REDIRECTS_EXCEEDED`) pada situs WordPress ber-trailing-slash dengan menambahkan `UrlNormalizer::normalizeForRequest()` (mempertahankan trailing slash untuk HTTP wire request sementara `normalize()` tetap menghapus trailing slash untuk deduplikasi DB), menyimpan `requestUrl` pada `ValidatedDestination`, membedakan `REDIRECT_LOOP_DETECTED` dari `MAX_REDIRECTS_EXCEEDED` disertai rantai redirect aman pada pesan error, menggunakan `$article->url` pada `SeoAuditService::execute()`, dan menambahkan 2 regression tests pada `SafeHttpCrawlerTest`.
  - **Reports (`fix(reports)`):** Memperbaiki `Undefined array key "scope"` pada `ReportDataService::build()` saat membuka `/reports` tanpa query `?scope=`, menambahkan `DEFAULT_SCOPE`, `ReportFilterRequest::normalizedFilters()`, dan validasi kondisional `end_date >= start_date`.
  - **Queue Processing (`fix(queue)`):** Menaikkan `database.retry_after` menjadi `240` detik (`> max job timeout 180s`), mengaktifkan `after_commit = true`, menambahkan `$failOnTimeout = true`, `$maxExceptions = 3`, dan hook `failed()` pada `RunSeoAuditJob`, `SyncGscPerformanceJob`, dan `ImportSitemapJob`, menambahkan deduplikasi pending dispatch pada `SeoAuditService` & `GscSyncService`, endpoint status JSON (`/audits/{audit}/status`, `/google/sync-runs/{syncRun}/status`), bounded frontend polling di `resources/js/app.js`, serta panduan worker Laragon pada `/operations`.
  - **Navigation (`fix(navigation)`):** Mengganti wildcard `audits.*` yang tumpang tindih pada `sidebar.blade.php` dengan daftar route eksplisit per menu agar membuka **Audit History** (`/audits/compare`) tidak ikut mengaktifkan **SEO Checker**.
  - **GSC Performance (`fix(gsc)`):** Mengaktifkan `Paginator::useBootstrapFive()` di `AppServiceProvider` (memperbaiki SVG pagination Tailwind yang merusak layout saat > 20 baris), menambahkan `.nb-select`, `.nb-table-toolbar` flex layout, `.nb-chart-box`, `.nb-preset-tabs`, `.nb-url-cell`, dan varian badge `success`/`danger`; memperbaiki slot `<x-slot:headerActions>`, filter tanggal overlap + per-hari, filter `device` & `country`, banner non-blocking `pending_run`, serta grafik Chart.js Top-10 bar aktual saat `DailyOverview` belum disinkronkan.
  - Menambahkan 7 regression tests baru (`QueueProcessingTest`, perluasan `ReportingAndOperationsTest`, `UiShellTest`, `GscSyncAndPerformanceTest`), sehingga total mencapai **110 tests (885 assertions)**.
- **PHASE 9 Hotfix — Google OAuth State & Session (`fix/gsc-oauth-state`):**
  - Memvalidasi kesesuaian origin (`scheme://host[:port]`) antara request inisiasi OAuth dan `GOOGLE_REDIRECT_URI` pada `GoogleOAuthService` & `GoogleConnectionController` (beserta peringatan + tautan kanonik pada `google/connection.blade.php`) untuk mencegah kegagalan validasi `state` akibat perbedaan host cookie sesi (mis. `seo-monitoring.test` / `localhost:8000` vs `127.0.0.1:8000`).
  - Memastikan penyimpanan sesi OAuth eksplisit (`$request->session()->save()`), header `Cache-Control: no-store, no-cache, must-revalidate`, pengikatan `state` ke `user_id` admin yang menginisiasi, serta `trim()` defensif pada `client_id`, `client_secret`, dan `redirect_uri`.
  - Menambahkan 2 regression tests pada `GoogleOAuthConnectionTest` (origin mismatch guard, database session round-trip, expired/wrong-user state rejection, dan whitespace trimming).

### Changed
- Mengganti konfigurasi aset bawaan starter (Tailwind) dengan Bootstrap 5.3 + Custom Neobrutalism CSS sesuai spesifikasi `docs/11_UI_UX_GUIDELINE.md`.
- Memperkuat `.gitignore` root untuk mengecualikan `.env.*`, key/certificate (`*.pem`, `*.key`, `*.p12`), credential JSON, dan dump/backup database (`*.sql`, `*.dump`, `*.bak`).

### Security
- **PHASE 11 — Security Hardening, Accessibility & Deployment Readiness (`feat/hardening`):**
  - Menambahkan middleware `AddSecurityHeaders` pada stack `web` (`X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, `Content-Security-Policy` dengan `frame-ancestors 'none'`, `Strict-Transport-Security` saat HTTPS, serta `Cache-Control: no-store` untuk halaman internal terautentikasi).
  - Menambahkan rate limiter `sensitive-mutations` (30/menit) dan `report-exports` (15/menit) pada endpoint ubah password, import CSV/sitemap, audit SEO, Google connect/sync/test, dan ekspor PDF/Excel, beserta halaman error Neobrutalism `429`.
  - Menambahkan `tabindex="-1"` pada `<main id="main-content">` untuk dukungan fokus keyboard skip-link dan command `php artisan app:readiness-check` (`--strict`) guna memeriksa kesiapan deployment tanpa membocorkan secret.
  - Memverifikasi 0 output Blade tak ter-escape (`{!!`), 0 kerentanan pada `composer audit`, dan menambahkan 4 security hardening tests (`SecurityHardeningTest`), sehingga total cakupan mencapai **103 tests (743 assertions)**.
- Menutup registrasi publik (`/register` tidak tersedia) karena aplikasi bersifat internal perusahaan.
- Menerapkan rate limiting login (5 percobaan per email+IP + throttle route) dan invalidasi sesi otomatis apabila akun pengguna dinonaktifkan (`is_active = false`).
- Memastikan seluruh file sensitif (`.env`, log runtime, cache, session, private keys) dikecualikan dari Git, menghapus default password hardcoded dari `DatabaseSeeder` (wajib dari `SEO_LOCAL_DEMO_PASSWORD` dan dinonaktifkan bila kosong/production), serta memverifikasi 0 kredensial nyata pada file kandidat commit.
