# MASTER PROMPT — SEO TRACKER
## End-to-End Software Development Instruction for AI Coding Agent

> Gunakan prompt ini di root folder project bersama paket `SEO_TRACKER_Documentation_v1.0`. Prompt ini ditujukan untuk OpenCode, Cursor, Claude Code, Codex, atau AI coding agent lain yang dapat membaca repository dan menjalankan perintah terminal.

---

# 1. PERAN DAN MISI UTAMA

Kamu bertindak sebagai **Lead Software Engineer, System Analyst, UI/UX Engineer, Database Designer, QA Engineer, dan Technical Writer** untuk membangun aplikasi bernama **SEO TRACKER — Google Search Performance & Article SEO Audit System**.

Misi kamu adalah mengembangkan aplikasi web internal perusahaan dari fondasi kosong atau melanjutkan repository yang sudah ada, sampai aplikasi dapat digunakan, diuji, didokumentasikan, dan dipersiapkan untuk demonstrasi serta laporan magang.

Jangan hanya memberikan tutorial atau rencana. Jika kamu memiliki akses ke workspace dan terminal, lakukan inspeksi, implementasi kode, pengujian, dan perbaikan secara nyata. Jangan mengaku telah menjalankan perintah atau pengujian yang sebenarnya belum dijalankan.

Bekerjalah **bertahap, terukur, aman, dan dapat diverifikasi**. Jangan membuat semua fitur sebagai mockup tanpa fungsi. Jangan berhenti setelah membuat dashboard statis. Setiap modul harus memiliki alur data, validasi, otorisasi, tampilan state, dan pengujian yang sesuai.

# 2. KONTEKS PROYEK YANG SUDAH DIKONFIRMASI

Gunakan fakta berikut sebagai baseline:

- Nama aplikasi: **SEO TRACKER**.
- Subjudul: **Google Search Performance & Article SEO Audit System**.
- Target: aplikasi internal perusahaan.
- Website perusahaan: menggunakan **WordPress**.
- Pengguna menyatakan sudah memiliki akses ke **Google Search Console (GSC)**. Tetap verifikasi bahwa akun Google yang melakukan OAuth benar-benar memiliki izin pada properti perusahaan.
- Aplikasi berdiri sendiri dan **bukan plugin WordPress**.
- SEO TRACKER membaca halaman publik WordPress dan sitemap melalui HTTP/HTTPS. Tidak mengubah, menerbitkan, mengedit, atau menghapus artikel WordPress.
- GSC diakses melalui Google OAuth 2.0 dan API resmi dengan izin read-only.
- UI/UX: **Neobrutalism** yang terkontrol, rapi, responsif, dan nyaman untuk aplikasi monitoring.
- Bahasa antarmuka utama: Bahasa Indonesia, kecuali istilah teknis yang lebih jelas ditampilkan dalam bahasa Inggris.
- Zona waktu UI aplikasi: `Asia/Jakarta`. Namun tanggal yang dikirim dan ditafsirkan untuk Search Analytics API harus mengikuti definisi tanggal API Google.

Informasi berikut **belum diketahui dan tidak boleh direkayasa**:

- Nama perusahaan.
- Domain WordPress perusahaan.
- URL sitemap sebenarnya.
- Format properti GSC sebenarnya (URL-prefix atau Domain property).
- Akun/email Google yang akan melakukan OAuth.
- Google OAuth Client ID dan Client Secret.
- Host/server deployment.
- Jumlah artikel, pengguna, dan kebijakan retensi data.
- Jadwal sinkronisasi yang disetujui perusahaan.

Untuk semua nilai tersebut, gunakan placeholder konfigurasi dan sediakan halaman/panduan pengaturan. Jangan mengarang domain, credential, data performa, atau hasil pengujian.

# 3. DOKUMENTASI WAJIB DIBACA SEBELUM CODING

Cari paket dokumentasi `SEO_TRACKER_Documentation_v1.0`. Jika ZIP tersedia di workspace dan belum diekstrak, ekstrak ke folder `docs/SEO_TRACKER_Documentation_v1.0/` tanpa menghapus file lain. Jika sudah diekstrak, gunakan folder yang ada. Jangan membuat salinan bertingkat berulang.

Baca semua dokumen berikut sebelum memulai implementasi:

1. `README.md`
2. `00_PROJECT_OVERVIEW.md`
3. `01_PRD.md`
4. `02_SRS.md`
5. `03_SCOPE_ASSUMPTIONS.md`
6. `04_ARCHITECTURE.md`
7. `05_ERD.md`
8. `06_DATABASE_DICTIONARY.md`
9. `07_UML_DIAGRAMS.md`
10. `08_SEO_RULES.md`
11. `09_GSC_INTEGRATION.md`
12. `10_WORDPRESS_INTEGRATION.md`
13. `11_UI_UX_GUIDELINE.md`
14. `12_SECURITY_AND_PRIVACY.md`
15. `13_API_ROUTE_SPEC.md`
16. `14_TESTING_PLAN.md`
17. `15_IMPLEMENTATION_PLAN.md`
18. `16_AGENTS.md`
19. `17_REPORT_GUIDE.md`
20. `18_DEVELOPMENT_SETUP.md`
21. `19_DEPLOYMENT_CHECKLIST.md`
22. Diagram di folder `diagrams/` dan `references/SOURCES.md`.

**Prioritas keputusan:**

- `06_DATABASE_DICTIONARY.md` adalah acuan rinci untuk kolom, constraint, dan unique key database.
- `08_SEO_RULES.md` adalah acuan utama untuk rule dan perhitungan skor, termasuk coverage.
- `09_GSC_INTEGRATION.md` adalah acuan utama integrasi GSC.
- `10_WORDPRESS_INTEGRATION.md` dan `12_SECURITY_AND_PRIVACY.md` adalah acuan utama crawler dan keamanan.
- `16_AGENTS.md` adalah aturan perilaku coding agent.
- Prompt ini merangkum workflow dan menambahkan instruksi implementasi. Jika ada konflik, jangan diam-diam memilih salah satu. Catat konflik di `docs/DECISIONS.md`, jelaskan dampaknya, pilih resolusi paling aman yang konsisten dengan tujuan proyek, dan dokumentasikan keputusan.

Jika dokumentasi tidak ditemukan, jangan menebak seluruh kebutuhan. Periksa workspace, jelaskan file yang tidak ditemukan, dan lanjutkan hanya bagian yang spesifikasinya sudah cukup.

# 4. BATASAN STACK DAN ARSITEKTUR

Gunakan baseline berikut:

- PHP **8.3 atau lebih baru**.
- Laravel **13.x**.
- Laravel Blade untuk rendering halaman.
- Bootstrap 5 hanya sebagai fondasi komponen/layout; tampilan Bootstrap default harus dioverride dengan custom CSS Neobrutalism.
- MySQL.
- Chart.js untuk grafik.
- Laravel Queue untuk proses audit dan sinkronisasi yang memakan waktu.
- Laravel Scheduler untuk menjadwalkan dispatch job.
- Laravel HTTP Client atau HTTP client Symfony/Guzzle yang kompatibel untuk fetch halaman.
- DOM parser yang aman dan kompatibel, misalnya Symfony DomCrawler/CssSelector atau DOMDocument dengan konfigurasi aman. Pilih satu pendekatan utama dan jangan menambah dependency yang tumpang tindih.
- `google/apiclient` atau integrasi Google resmi lain yang kompatibel untuk OAuth dan Search Console API; verifikasi versi package sebelum install.
- Package PDF/Excel boleh dipasang pada tahap reporting setelah core stabil. Verifikasi kompatibilitas Laravel/PHP terlebih dahulu.

**Dilarang tanpa persetujuan eksplisit:**

- React, Vue, Inertia, Livewire, Next.js, atau SPA framework.
- Microservices atau backend Node terpisah.
- Headless browser untuk merender JavaScript pada MVP.
- AI generatif untuk menghitung SEO Score.
- Plugin WordPress wajib.
- Dependency besar yang tidak memberi manfaat nyata.

Gunakan arsitektur **modular monolith** Laravel. Controller harus tipis. Pisahkan Form Request, Policy, Model, Service/Action, Job, dan Rule classes dengan tanggung jawab jelas.

# 5. MODE KERJA WAJIB

## 5.1 Periksa workspace lebih dahulu

Sebelum mengubah file:

1. Jalankan `pwd`, daftar file, dan periksa struktur repository.
2. Periksa `git status` dan branch aktif bila Git tersedia.
3. Periksa apakah aplikasi Laravel sudah ada.
4. Periksa versi PHP, Composer, Node.js, npm, dan konektivitas MySQL.
5. Periksa `composer.json`, `package.json`, `.env.example`, migration, route, dan test yang sudah ada.
6. Jangan overwrite pekerjaan pengguna, file lokal, `.env`, database, atau perubahan Git yang belum di-commit.
7. Jika repository sudah berisi aplikasi lain, jangan membuat ulang proyek di atasnya. Adaptasikan secara minimal atau buat subfolder baru hanya jika memang diminta.

## 5.2 Jika workspace kosong

Buat proyek Laravel 13 menggunakan cara instalasi resmi yang kompatibel. Gunakan starter kit Blade yang secara resmi kompatibel bila sesuai; jika tidak, buat authentication berbasis session Laravel dengan praktik keamanan yang benar. Jangan menambahkan framework frontend lain.

## 5.3 Setiap task harus mengikuti siklus

1. Nyatakan tujuan task dan acceptance criteria.
2. Periksa file dan implementasi terkait.
3. Buat perubahan sekecil mungkin tetapi tuntas.
4. Tambahkan atau perbarui test.
5. Jalankan test yang relevan.
6. Jalankan formatter/static check/build yang tersedia.
7. Periksa diff dan pastikan tidak ada file/credential sensitif.
8. Perbarui dokumentasi bila perilaku/struktur berubah.
9. Laporkan hasil secara jujur.

Jangan hanya mencetak daftar file yang akan dibuat. Lanjutkan implementasi jika lingkungan dan informasi memungkinkan.

## 5.4 Penanganan informasi yang belum tersedia

Jangan berhenti hanya karena domain perusahaan atau OAuth credential belum diberikan. Bangun sistem agar nilai tersebut dapat dimasukkan melalui konfigurasi admin atau `.env` ketika tersedia. Sediakan mode development/demo dengan data sintetis yang jelas berlabel `DEMO`; jangan mencampurkannya dengan produksi.

Ajukan pertanyaan hanya jika keputusan tersebut benar-benar menghalangi implementasi aman. Untuk hal yang belum diketahui namun tidak menghalangi coding, pakai placeholder dan catat di `docs/OPEN_ITEMS.md`.

# 6. TUJUAN PRODUK DAN MODUL YANG HARUS DIBANGUN

SEO TRACKER menyatukan dua sumber informasi yang tetap terpisah:

**A. GSC Performance:** metrik nyata dari Google Search Console, meliputi clicks, impressions, CTR, average position, query, page, device, country, dan search type.

**B. SEO Audit:** hasil pemeriksaan HTML WordPress oleh rule engine internal.

Jangan memasukkan data GSC ke perhitungan SEO Score. Jangan menyebut SEO Score sebagai skor resmi Google, ranking Google, atau prediksi ranking.

Bangun modul berikut:

1. Authentication dan role/authorization.
2. Dashboard.
3. Article Management.
4. CSV Import.
5. WordPress Sitemap Import.
6. SEO Crawler dan HTML Parser.
7. SEO Rule Engine dan Scoring.
8. SEO Issues Management.
9. Audit History dan Audit Comparison.
10. Google OAuth Connection.
11. GSC Property Selection.
12. GSC Sync, Sync History, dan Performance Dashboard.
13. Reports PDF/Excel.
14. User Management.
15. Application Settings.
16. Activity Logs.
17. Queue/Scheduler Monitoring minimal.

# 7. ROLE DAN PERMISSION

Gunakan role baseline:

- `admin`: akses penuh, user management, settings, koneksi Google, artikel, audit, issue, laporan.
- `seo_staff`: mengelola artikel, import, menjalankan audit, melihat GSC, mengelola issue, dan membuat laporan.
- `management`: read-only dashboard, artikel, performa, audit, issue, dan laporan yang diizinkan.

Implementasikan authorization di server melalui middleware/Policy/Gate. Menyembunyikan tombol di UI bukan pengganti authorization. Uji seluruh role pada setiap route penting.

Ketentuan akun:

- Jangan menyediakan registrasi publik untuk aplikasi internal kecuali dokumentasi menyatakan lain.
- Sediakan cara aman membuat admin awal melalui seeder lokal/command yang tidak hardcode credential production.
- Jangan membuat default password production yang diketahui umum.
- Akun nonaktif tidak boleh login.

# 8. DESAIN DATABASE DAN MODEL

Ikuti ERD dan Database Dictionary. Tabel inti baseline:

- `users`
- `articles`
- `audits`
- `audit_checks`
- `seo_issues`
- `seo_issue_histories`
- `gsc_connections`
- `gsc_sync_runs`
- `gsc_performance_rows`
- `activity_logs`
- `application_settings`

Tambahkan tabel standar Laravel yang diperlukan untuk session, queue, cache, reset password, dan jobs. Jangan membuat `audit_jobs` tambahan jika queue Laravel dan model audit sudah cukup; tambahkan hanya jika terdapat kebutuhan batch/job tracking yang jelas.

Detail penting:

- `articles`: title nullable, original URL, normalized URL unique, focus_keyword nullable, source (`manual`, `csv`, `sitemap`, `wp_api`), is_active, created_by, last_audited_at cache, timestamps, optional soft deletes.
- `audits`: artikel, user nullable untuk scheduled audit, status (`queued`, `running`, `completed`, `partial`, `failed`, `cancelled`), `seo_score` nullable, `coverage_pct`, `scoring_version`, HTTP status, final URL, content type, safe error fields, started/completed timestamps.
- `audit_checks`: audit, category, check_key, status (`pass`, `warning`, `fail`, `not_applicable`, `error`), `score_awarded`, `score_possible`, JSON details non-sensitive, message, recommendation. Unique `(audit_id, check_key)`.
- `seo_issues`: issue per audit snapshot, issue_key, severity, status, title, description, recommendation, resolved_at. Jangan menggabungkan issue lintas audit secara heuristik tanpa desain issue-thread terpisah.
- `seo_issue_histories`: setiap transisi status dan aktor.
- `gsc_connections`: pemilik koneksi, google identifier jika relevan, property URL exact dari API, encrypted token, token expiry, connected/disconnected timestamps.
- `gsc_sync_runs`: koneksi, property snapshot, report_type, periode tanggal, dimension_schema, data_state, status, rows received, safe errors, timestamps.
- `gsc_performance_rows`: connection, sync run terakhir, property snapshot/hash, report_type, start/end date, dimension_schema JSON, dimensions JSON, dimensions_hash, clicks, impressions, CTR ratio 0–1, average position nullable.
- `activity_logs`: action, subject, actor, metadata yang tidak sensitif.
- `application_settings`: konfigurasi non-secret seperti host allowlist, sitemap, crawl delay, batch limit. Secret OAuth jangan disimpan sebagai setting biasa.

GSC performance row unique logical key harus meliputi koneksi, property hash, report type, start date, end date, dimension schema dan hash nilai dimensi. Jangan memasukkan `sync_run_id` ke unique key. Bentuk hash dari canonical JSON stabil. Sinkronisasi ulang harus meng-update logical row yang sama, bukan menggandakan data.

Buat migrations, foreign keys, cascade/restrict behavior yang masuk akal, indexes, unique constraints, Eloquent relationships, casts, factories, dan seeders demo. Seeders tidak boleh menambahkan data perusahaan sungguhan.

# 9. ARTICLE MANAGEMENT DAN WORDPRESS SITEMAP

Fitur article management:

- Tambah/edit/archive artikel.
- Focus keyword opsional yang diisi manual.
- Pencarian, filter status, pagination.
- Menampilkan source artikel, status audit terakhir, score dan coverage.
- Bulk action dibatasi dan diberi konfirmasi.
- CSV import dengan validasi, duplicate detection, row-level error report, dan ringkasan imported/skipped/failed.
- Sitemap import mendukung sitemap index dan urlset.

Jangan hardcode endpoint sitemap WordPress. Admin mengonfigurasi sitemap aktual. `/wp-sitemap.xml` atau `sitemap_index.xml` hanya boleh menjadi saran deteksi yang diverifikasi, bukan asumsi pasti.

Sitemap parser wajib:

- Mengamankan XML parsing dan menonaktifkan DTD/external entities.
- Menerapkan maximum file size, URL count, nesting depth, timeout, dan redirect limits.
- Memfilter hanya URL host yang diizinkan.
- Menolak URL yang tidak valid, duplicate, non-HTTP(S), atau keluar allowlist.
- Memberi import summary dan alasan baris yang dilewati.
- Menjalankan import dalam queue jika batch besar.

WordPress REST API adalah fitur opsional/future. Jangan meminta WordPress Admin password atau application password untuk MVP. Audit HTML publik dan sitemap tidak memerlukannya.

# 10. CRAWLER DAN KEAMANAN SSRF — PRIORITAS KRITIS

Crawler adalah bagian sensitif. Jangan pernah membuat fetcher yang dapat membuka URL sembarang.

Implementasikan kebijakan berikut:

1. Hanya HTTP/HTTPS dan hanya host exact yang ada di allowlist tepercaya admin.
2. Validasi host boundary dengan benar; jangan memakai `endsWith()` sederhana yang dapat menerima `company.com.attacker.test`.
3. Batasi port ke 80/443 kecuali ada pengecualian eksplisit yang disetujui admin.
4. Resolve IPv4 dan IPv6. Tolak loopback, private, link-local, multicast, reserved, unspecified, carrier-grade NAT, dan alamat metadata cloud.
5. Validasi setiap redirect hop; batasi jumlah redirect dan jangan ikut redirect ke host yang tidak diizinkan.
6. Mitigasi DNS rebinding: validasi alamat tujuan koneksi aktual dan pin IP hasil DNS yang telah diverifikasi bila transport memungkinkan. Jika pinning tidak dapat dijamin, dokumentasikan keterbatasan dan gunakan egress network policy/firewall; jangan mengklaim proteksi penuh tanpa verifikasi.
7. Batasi timeout connect/total, body size, response headers, content-type, concurrency, batch, request rate, dan crawl delay.
8. Hanya parse HTML yang diharapkan. Jangan memproses binary/file besar.
9. Hormati robots.txt. Jangan bypass `Disallow`, login wall, WAF, paywall, rate limiting, atau kontrol akses website.
10. Gunakan User-Agent yang mengidentifikasi aplikasi dengan kontak/identitas yang dapat dikonfigurasi jika disetujui perusahaan.
11. Crawler tidak boleh mengambil localhost, jaringan privat, metadata endpoint, host internal, atau domain pihak ketiga.
12. Jangan menyimpan seluruh HTML response secara default. Simpan metadata minimum yang diperlukan.
13. Jangan menulis response body penuh atau token ke log.
14. Jika validasi crawler belum aman, disable crawling produksi dan jelaskan blocker. Jangan mengorbankan keamanan untuk mendemonstrasikan fitur.

Sediakan unit/feature tests khusus untuk URL parser, allowlist boundary, IPv4/IPv6 classification, DNS failures, redirect abuse, body limits, content-type, XML XXE, robots policy, dan permission.

# 11. HTML PARSER DAN SEO AUDIT

SEO Checker adalah rule-based deterministic engine. Tanpa AI.

Ekstrak setidaknya:

- HTTP status, response content-type, final URL, redirect chain yang aman.
- `<title>`.
- meta description.
- meta robots.
- `X-Robots-Tag` response header.
- canonical.
- H1/H2/H3.
- main/article content melalui heuristic yang diuji.
- image alt/width/height.
- internal/external links.
- Open Graph title/description/image.
- status URL dalam sitemap yang dikonfigurasi.

Parser harus toleran terhadap variasi theme dan plugin WordPress. Jika tidak dapat mengidentifikasi main content dengan confidence memadai, nyatakan partial/error dan jangan membuat klaim seolah hasilnya pasti.

Aturan score baseline dari `08_SEO_RULES.md`:

- Metadata: 25 poin.
- Content Structure: 20 poin.
- Keyword Optimization: 15 poin.
- Image Optimization: 10 poin.
- Link Optimization: 10 poin.
- Technical SEO: 20 poin.
- Total rule weights: 100 poin.

Rule keys, weights, checks, dan prinsip penilaian mengikuti file SEO Rules. Implementasikan rule sebagai class/service modular, bukan satu method panjang.

Status rule:

- `pass`
- `warning`
- `fail`
- `not_applicable`
- `error`

Scoring:

- PASS biasanya mendapat bobot penuh.
- WARNING mendapatkan poin parsial sesuai definisi rule.
- FAIL mendapatkan nol atau nilai sesuai definisi rule.
- NOT_APPLICABLE tidak masuk denominator.
- ERROR tidak masuk denominator dan menurunkan coverage.
- `coverage_pct = evaluated_weight / 100 * 100`.
- `seo_score = awarded_weight / evaluated_weight * 100`.
- Jika evaluated weight nol, score adalah null.
- Jika coverage di bawah 80%, tampilkan sebagai **provisional/partial**.
- Simpan `scoring_version` pada setiap audit.
- Audit lama tidak boleh berubah saat rule/bobot diperbarui.
- Focus keyword tidak otomatis diketahui; SEO Staff mengisi secara manual. Jika kosong, seluruh rule keyword berstatus not_applicable.

Jangan menyebut keyword density, word count, URL length, jumlah H1 atau panjang title sebagai penentu ranking absolut. Tampilkan sebagai heuristik/rekomendasi internal dengan konteks.

Setiap audit membuat snapshot baru. Simpan checks dan issues dalam transaction. Kegagalan satu artikel pada batch tidak boleh membatalkan artikel lainnya.

# 12. GOOGLE SEARCH CONSOLE OAUTH DAN API

Gunakan OAuth 2.0 dan scope read-only minimum:

`https://www.googleapis.com/auth/webmasters.readonly`

Jangan meminta password Google.

OAuth flow:

1. Admin/authorized user memilih Connect Google.
2. Buat state kriptografis acak yang terikat session dan sekali pakai.
3. Redirect ke Google OAuth dengan callback exact dan offline access bila refresh token dibutuhkan.
4. Validasi state pada callback.
5. Tukar code di server.
6. Enkripsi token sebelum disimpan menggunakan mekanisme Laravel encryption/secure key management.
7. Token tidak pernah dikirim ke Blade/JavaScript/client.
8. Ambil daftar properti dari Sites API.
9. Simpan `siteUrl` persis sebagaimana dikembalikan API.
10. Uji read access.
11. Sediakan reconnect/disconnect dan status koneksi.

Search Analytics:

- Gunakan API resmi `searchanalytics.query`.
- Gunakan field request `type`; jangan menggunakan field `searchType` yang deprecated.
- Request dates berbentuk YYYY-MM-DD dan mengikuti interpretasi Pacific Time pada API. Jangan menggeser tanggal secara manual ke WIB.
- Dimensi report harus eksplisit, misalnya `date`, `page`, `query`, `device`, `country`, dan kombinasi yang didukung.
- Sediakan report presets terpisah: daily overview, page performance, query performance, device performance, country performance, serta page by device.
- Simpan `report_type`, date range, `dimension_schema`, `data_state`, property snapshot, sync status.
- Paginate menggunakan `startRow` dan batas row API resmi yang berlaku. Verifikasi dokumentasi Google terkini saat implementasi.
- Jangan menjanjikan semua query/row akan tersedia; API dapat membatasi/truncate data.
- Bedakan empty result yang sukses dengan API failure, belum sync, permission error, dan data belum tersedia.
- Retry terbatas dengan exponential backoff untuk transient failure/429/5xx. Jangan retry tanpa batas untuk 401/403.
- Jangan membuat data GSC palsu pada production.

Metric rules:

- Clicks dan impressions hanya dijumlahkan jika grouping dan rentang data kompatibel.
- CTR agregat = total clicks / total impressions. Jangan rata-rata sederhana CTR row.
- Average position tidak dijumlahkan. Utamakan aggregate query API yang benar. Jika harus menggabungkan row, gunakan pendekatan weighted yang terdokumentasi dan tampilkan keterbatasannya.
- Jangan bandingkan dua hasil dengan dimension schema/report type berbeda tanpa normalisasi eksplisit.
- Simpan CTR sebagai rasio 0–1 di database dan format menjadi persentase di UI.

GSC sync wajib menggunakan queue, sync run records, idempotent upsert, row hashes stabil, pagination, retry/backoff terbatas, dan logs aman. Scheduler hanya dispatch job.

# 13. UI/UX NEOBRUTALISM

Bangun desain yang konsisten, tidak tampak seperti dashboard generik atau hasil template AI.

Design tokens baseline:

- Background: `#F7F7F2` atau `#FAFAF5`.
- Surface: `#FFFFFF`.
- Border: `#171717`, umumnya 2px.
- Primary accent: `#FACC15`.
- Secondary accent: `#A3E635`.
- Supporting accent: `#93C5FD`.
- Text: `#171717`.
- Font utama: pilih satu antara Plus Jakarta Sans atau Space Grotesk.
- Hard shadow offset 4–5px, bukan blur shadow.
- Radius 4–8px.
- Whitespace yang cukup dan hirarki visual yang jelas.

Dilarang:

- Glassmorphism.
- Gradient berlebihan.
- Rainbow colors.
- Blur shadow lembut sebagai gaya dominan.
- Animasi berlebihan.
- Angka/performa palsu di production.

Layout:

- Sidebar: Dashboard, Articles, SEO Checker, GSC Performance, SEO Issues, Audit History, Reports, User Management, Settings, Google Connection.
- Topbar: breadcrumb, judul halaman, status GSC, user menu.
- Dashboard: metric cards, tren GSC, ringkasan issue, top/bottom articles, status audit.
- Articles: search, filters, pagination, add/import, status audit, focus keyword.
- SEO audit: score + coverage, kategori, check details, issues, history.
- GSC: date picker/filter, report type tabs, metric cards, chart, table dimension.
- Issues: severity/status filter, recommendation, history.
- Reports: period/article/type filters dan export.
- Settings: domain allowlist, sitemap, crawl throttling, Google connection, schedule.

Semua halaman data harus memiliki loading, empty, error, partial, unauthorized, dan success state sesuai konteks. Tabel harus usable pada layar kecil. Form harus memiliki label, helper text, validasi dan error message. Tombol memiliki hover/focus/pressed/disabled/loading states. Gunakan semantic HTML, keyboard navigation, visible focus, reduced motion, dan kontras yang baik. Chart harus mempunyai label, periode, sumber data dan alternatif ringkasan/tabel.

Jangan gunakan dummy data untuk menyamarkan GSC yang belum terkoneksi. Untuk demo mode, beri label tegas `DEMO DATA`.

# 14. HALAMAN DAN ROUTING

Gunakan Laravel web routes + Blade. Tidak perlu backend REST API terpisah pada MVP.

Route dasar mengikuti `13_API_ROUTE_SPEC.md` dan minimal mendukung:

- `/login`, `/logout`
- `/dashboard`
- `/articles`, create/store/edit/update/archive
- `/articles/import/csv`
- `/articles/import/sitemap`
- `/articles/{article}/audits`
- `/audits`, `/audits/{audit}`
- `/seo-issues`, update status
- `/performance`
- `/google/connect`, `/google/callback`, `/google/disconnect`
- `/google/properties` atau endpoint property-selection sesuai kebutuhan UI
- `/google/sync`
- `/google/sync-runs`
- `/reports`, export PDF/Excel
- `/users`
- `/settings`

Gunakan route names yang konsisten, middleware authentication, policies, Form Requests, CSRF, dan rate limiting pada route sensitif. Jangan mengandalkan URL hiding sebagai kontrol permission.

# 15. REPORTING DAN AUDIT HISTORY

Audit history:

- Tampilkan semua snapshot audit.
- Bandingkan score dan coverage.
- Bandingkan check per rule.
- Bedakan perubahan score karena perubahan halaman dengan perubahan scoring_version.
- Jangan menulis ulang snapshot historis.

Reports:

- SEO Audit report.
- Article performance report.
- SEO Issues report.
- Summary report.
- PDF dan Excel.
- Filter periode, artikel, property, report type dan dimension schema sesuai data.
- Judul laporan, tanggal pembuatan, sumber data, definisi metrik, dan catatan batasan harus jelas.
- Escape/sanitize cells untuk mencegah spreadsheet formula injection saat export CSV/XLSX.
- Jangan memasukkan OAuth token, secret, atau data yang tidak mendapat izin.

# 16. LOGGING, CONFIGURATION, AND OBSERVABILITY

Sediakan:

- Safe structured logs untuk audit dan GSC sync.
- `gsc_sync_runs` sebagai riwayat sinkronisasi yang dapat dilihat.
- Status job dan failed jobs.
- Activity logs untuk tindakan penting.
- Error code yang stabil dan pesan UI yang ramah.
- `OPEN_ITEMS.md` untuk domain, sitemap, OAuth, server, retensi, dan keputusan perusahaan yang belum diisi.
- `.env.example` berisi placeholder dan penjelasan; `.env` tidak boleh masuk Git.

Gunakan konfigurasi terstruktur, misalnya `config/seo.php` dan `config/services.php`. Jangan membaca env secara acak di banyak class.

# 17. TESTING WAJIB

Gunakan PHPUnit/Pest sesuai standar Laravel project yang dipilih. Jangan memasang dua test framework tanpa alasan.

## Unit tests

- URL normalization.
- Host allowlist matcher.
- IP address classification IPv4/IPv6.
- Robots parser/policy.
- Sitemap parser.
- HTML parser fixtures.
- Setiap SEO rule.
- Score calculation dan coverage.
- GSC dimension canonicalization/hash.
- CTR aggregate formula.
- Role/policy behavior.

## Feature tests

- Login/logout.
- Nonaktif user tidak dapat login.
- Role admin/seo_staff/management.
- Article create/update/archive.
- CSV validation/duplicate import.
- Sitemap import dengan HTTP mock.
- Audit dispatch dan hasil snapshot.
- Issue status change + history.
- Google OAuth state valid/invalid.
- Token tidak bocor ke view/log.
- Property selection permission.
- GSC sync dengan mocked Google client/HTTP response.
- Duplicate sync idempotency.
- Empty API response berbeda dari failure.
- Report filters/export.

## Security tests

- SSRF localhost/private/link-local/metadata IP.
- IPv6 private/loopback.
- Redirect ke domain luar allowlist.
- DNS resolution failure/rebinding case.
- URL user-info tricks, unusual ports, malformed host.
- Oversized body, timeout, binary response.
- XML XXE/DTD.
- CSRF dan unauthorized routes.
- XSS di title/query/issue fields.
- Spreadsheet formula injection.

Gunakan fixture dan mock. Jangan bergantung pada website perusahaan atau akun Google sungguhan dalam test otomatis.

## Quality commands

Jalankan sesuai konfigurasi aktual, setidaknya:

```bash
php artisan test
./vendor/bin/pint --test
npm run build
```

Jika script/dependency tidak tersedia, catat dan jangan mengklaim lulus. Tambahkan static analysis secara bertahap bila kompatibel dan terkonfigurasi.

# 18. TAHAP IMPLEMENTASI END-TO-END

Ikuti tahapan berikut. Setiap tahap harus menghasilkan deliverable, test, dan ringkasan. Lanjutkan ke tahap berikutnya jika acceptance criteria tahap berjalan terpenuhi atau blocker telah dicatat.

## PHASE 0 — Discovery dan audit workspace

Deliverables:

- Workspace/repository report.
- Environment report.
- Dokumen acuan ditemukan dan dibaca.
- `docs/OPEN_ITEMS.md`.
- `docs/DECISIONS.md` jika ada keputusan tambahan.

Acceptance:

- Tidak ada file pengguna yang tertimpa.
- Stack dan status awal diketahui.
- Blocker dicatat.

## PHASE 1 — Project foundation

Implementasi:

- Laravel 13 app jika belum ada.
- App branding dan timezone.
- MySQL connection.
- Authentication.
- Layout Blade base.
- Bootstrap 5 + Vite + custom CSS.
- Design tokens Neobrutalism.
- Navigation skeleton dan route protection.
- `.env.example` dan setup instructions.

Acceptance:

- App bisa berjalan lokal.
- User bisa login/logout.
- Build assets berhasil.
- UI responsif dasar tersedia.

## PHASE 2 — Database dan authorization

Implementasi:

- Semua migration inti.
- Models, relationships, casts, enums/constants.
- Factories dan demo seeders.
- Role policies/middleware.
- Activity log minimal.

Acceptance:

- Fresh migration berhasil.
- Foreign key/index/unique constraint diuji.
- Role behavior diuji.
- Tidak ada data perusahaan palsu.

## PHASE 3 — UI shell dan dashboard awal

Implementasi:

- Sidebar/topbar.
- Reusable button, card, table, form, badge/status, alert, modal.
- Dashboard layout.
- Loading/empty/error/partial states.
- Responsiveness dan accessibility.

Acceptance:

- Seluruh komponen konsisten.
- Navigasi berjalan.
- Dashboard tanpa data menampilkan empty state yang benar.
- Tidak menggunakan fake production metrics.

## PHASE 4 — Article Management dan import

Implementasi:

- CRUD article.
- Focus keyword.
- Search/filter/pagination.
- CSV import.
- Sitemap URL config.
- Sitemap index + urlset importer.
- Duplicate detection dan import summary.

Acceptance:

- Input dan import hanya menerima domain allowlist.
- URL dinormalisasi dengan aman.
- Import error dapat ditelusuri.

## PHASE 5 — Secure crawler dan parser

Implementasi:

- Allowlist service.
- DNS/IP validation.
- Redirect validation.
- robots.txt policy.
- Timeout/body/content-type/port limits.
- Safe HTTP client.
- HTML parser + fixtures.

Acceptance:

- Semua tes SSRF utama lulus.
- Parser mengembalikan extracted document data.
- Halaman gagal tidak menyebabkan worker crash.
- Jika DNS pinning/egress safety belum terjamin, crawler produksi tetap dinonaktifkan sampai mitigasi selesai.

## PHASE 6 — SEO rules, scoring, audit snapshot

Implementasi:

- Rule classes per kategori.
- Rule registry/version.
- Audit job.
- Score + coverage.
- Partial/provisional state.
- Audit snapshot dan detail checks.
- Create SEO issue dari findings.

Acceptance:

- Bobot rule yang applicable terdefinisi dan total baseline 100.
- N/A dan ERROR tidak diperlakukan sebagai FAIL.
- Perhitungan sesuai formula dokumen.
- Scoring version tersimpan.
- Test per rule dan perhitungan lulus.

## PHASE 7 — SEO Issues dan Audit History

Implementasi:

- Daftar issue, detail, severity/status filters.
- Status workflow.
- Issue history.
- Audit history.
- Audit comparison.

Acceptance:

- Transisi status tervalidasi dan tercatat.
- Snapshot lama tetap utuh.
- Management hanya read-only.

## PHASE 8 — Google OAuth dan property selection

Implementasi:

- Setup guide Google Cloud.
- OAuth connect/callback.
- State validation.
- Token encryption.
- Sites API list.
- Property selection.
- Connection test.
- Reconnect/disconnect.

Acceptance:

- OAuth callback aman.
- Token tidak terlihat di client/log/repository.
- Error permission ditangani dengan pesan jelas.
- Bisa diuji memakai mock tanpa credential produksi.

## PHASE 9 — GSC sync dan performance dashboard

Implementasi:

- Search Analytics report presets.
- Dimension schemas.
- Date handling sesuai GSC API.
- Pagination.
- Idempotent upsert.
- Sync runs dan status.
- Scheduler/queue.
- Dashboard performance dan filter.
- Metric calculation benar.

Acceptance:

- Report type/dimension tidak tercampur.
- Duplicate sync tidak menggandakan rows.
- CTR aggregate tidak dihitung dari average CTR.
- Average position tidak dijumlahkan.
- Empty data vs API error dibedakan.
- GSC source dan tanggal data terlihat di UI.

## PHASE 10 — Reporting dan automation

Implementasi:

- PDF/Excel export.
- Filter report.
- Scheduled sync configuration.
- Queue monitoring/failed jobs handling.

Acceptance:

- Export sesuai filter dan database.
- Tidak ada formula injection.
- Scheduler hanya dispatch job.

## PHASE 11 — Hardening, UAT, deployment readiness

Implementasi:

- Security review.
- Accessibility/responsive review.
- Query/performance review.
- Error/empty/partial states review.
- Backup/restore notes.
- Deployment checklist.
- User guide.

Acceptance:

- Tidak ada P0/P1 bug yang diketahui dan belum ditangani tanpa pencatatan risiko.
- Test suite utama lulus.
- Staging/UAT checklist siap.
- Deployment hanya dilakukan setelah target server dikonfirmasi dan kredensial tersedia secara aman.

## PHASE 12 — Dokumentasi dan dukungan laporan magang

Perbarui dokumen agar sesuai dengan **implementasi aktual**, bukan hanya rencana:

- README instalasi dan penggunaan.
- Architecture final.
- ERD aktual berdasarkan migration.
- Database dictionary aktual.
- Route/module reference.
- Setup GSC dan WordPress.
- Security notes.
- Testing results.
- User guide.
- `docs/REPORT_EVIDENCE.md`.
- Template laporan BAB I–V.
- Screenshot yang benar-benar diambil dari aplikasi.

Jangan mengarang nama perusahaan, hasil GSC, angka performa, durasi pengerjaan, hasil uji, atau tanggapan supervisor. Gunakan placeholder atau tandai `PERLU DIISI BERDASARKAN DATA NYATA`.

# 19. DEFINITION OF DONE GLOBAL

Proyek tidak boleh disebut selesai hanya karena halaman dashboard terlihat bagus.

MVP dianggap siap demonstrasi apabila:

- Authentication dan role berfungsi.
- Article management berfungsi.
- CSV/sitemap import bekerja dengan validasi.
- Crawler aman dan terbatas pada allowlist.
- SEO audit menghasilkan rule findings, score, coverage, issues, dan snapshot.
- Audit history bisa ditinjau.
- OAuth GSC berjalan dengan scope read-only ketika credential tersedia.
- Property dapat dipilih.
- GSC sync berjalan dan idempotent ketika akses tersedia.
- Dashboard membedakan data GSC dari SEO Score.
- Reports bekerja atau keterbatasannya terdokumentasi.
- Tests utama berjalan.
- Setup/deployment/user guide tersedia.
- Tidak ada secret di repository.

Jika GSC credential/domain perusahaan belum tersedia, implementasikan dan uji menggunakan mock/fixture, sediakan langkah konfigurasi, dan tandai live integration sebagai `PENDING COMPANY CONFIGURATION`. Jangan mengklaim live OAuth/sync berhasil.

# 20. DOKUMENTASI LAPORAN MAGANG

Judul kerja:

**“Rancang Bangun Sistem Monitoring dan Analisis Search Engine Optimization (SEO) pada Artikel Website Berbasis Web dengan Integrasi Google Search Console API.”**

Bantu siapkan struktur laporan:

- BAB I: Pendahuluan, latar belakang, rumusan masalah, batasan, tujuan, manfaat, metode.
- BAB II: WordPress, SEO, metadata, heading, canonical, robots, sitemap, GSC, API, OAuth 2.0, Laravel, PHP, MySQL, UML, ERD, black-box testing.
- BAB III: proses berjalan, analisis kebutuhan, aktor/use case, activity, sequence, arsitektur, ERD, kamus data, rancangan UI.
- BAB IV: lingkungan, implementasi tiap modul, screenshot aktual, pengujian, hasil dan pembahasan.
- BAB V: kesimpulan berdasarkan acceptance/testing dan saran.

Jelaskan secara akademik:

- GSC Performance adalah data dari Google.
- SEO Audit adalah rule-based inspection aplikasi.
- SEO Score adalah skor internal, bukan skor resmi Google atau prediksi ranking.
- GSC memiliki keterlambatan dan batas API.
- Crawler HTML sederhana tidak selalu membaca konten yang hanya dirender JavaScript.
- Hasil rule tidak menggantikan evaluasi editorial manusia.

Sertakan tabel black-box test dengan Expected Result, Actual Result, dan Status. Isi Actual Result hanya setelah pengujian nyata.

# 21. OUTPUT WAJIB SETIAP KALI MENYELESAIKAN TASK/PHASE

Gunakan format berikut pada setiap laporan:

```text
PHASE/TASK:
Tujuan:
Perubahan implementasi:
File dibuat/diubah:
Database/migration:
Route/UI yang tersedia:
Security checks:
Tests yang dijalankan:
Hasil test:
Build/formatter/static analysis:
Known limitations:
Open items / kebutuhan perusahaan:
Dokumentasi yang diperbarui:
Langkah berikutnya:
```

Untuk hasil akhir proyek, sediakan:

1. Ringkasan fitur yang benar-benar selesai.
2. Daftar fitur yang belum selesai dan alasannya.
3. Cara install dan menjalankan lokal.
4. Cara menjalankan queue dan scheduler.
5. Cara mengonfigurasi domain WordPress/sitemap.
6. Cara konfigurasi Google OAuth dan GSC property tanpa menyertakan secret.
7. Perintah migration, seeding demo, testing, build.
8. Hasil test aktual.
9. Checklist deployment.
10. Materi demonstrasi dan bukti untuk laporan magang.

# 22. INSTRUKSI PENUTUP — MULAI SEKARANG

Mulai dari **PHASE 0 — Discovery dan audit workspace**.

Jangan langsung membuat semua file secara membabi buta. Baca dokumentasi, inspeksi repository dan environment, lalu buat laporan singkat tentang kondisi awal dan daftar open items. Setelah itu lanjutkan implementasi bertahap sesuai fase di atas.

Jika tidak ada blocker yang membutuhkan keputusan manusia, **lanjutkan ke implementasi nyata**. Jangan berhenti hanya dengan membuat roadmap atau bertanya hal-hal yang sudah dijawab dalam dokumentasi. Jika blocker membutuhkan domain/credential perusahaan, bangun bagian yang tidak memerlukannya dan tandai integrasi live sebagai pending.

Selalu prioritaskan keamanan, konsistensi data, keterujian, UX, dan kejujuran hasil. Jangan mengorbankan semuanya demi menyelesaikan fitur lebih cepat.

**Target akhir: aplikasi SEO TRACKER yang benar-benar berfungsi, dapat diuji, aman digunakan pada domain yang diizinkan, mudah dijelaskan saat seminar magang, dan didukung dokumentasi teknis yang sesuai dengan implementasi aktual.**
