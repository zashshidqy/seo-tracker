# PROJECT DISCOVERY REPORT — SEO TRACKER

**Proyek:** SEO TRACKER — Google Search Performance & Article SEO Audit System  
**Fase:** PHASE 0 — Project Discovery & Environment Audit  
**Tanggal Audit:** 7 Desember 2026  
**Workspace:** `C:\laragon\www\seo-monitoring`  
**Status:** Selesai diaudit — menunggu tinjauan dan persetujuan sebelum masuk ke PHASE 1

---

## 1. Ringkasan Dokumentasi yang Ditemukan

Seluruh paket dokumentasi baseline v1.0 ditemukan di dalam subfolder `docs/` (bukan di root workspace). Semua file telah dibaca dan diverifikasi tanpa mengubah isi aslinya.

### 1.1 Daftar Dokumen Utama (`docs/`)

| No | File | Lokasi | Ukuran | Ringkasan Isi |
|---|---|---|---:|---|
| 1 | `README.md` | `docs/README.md` | 3.894 B | Ikhtisar paket dokumentasi v1.0, keputusan baseline, daftar placeholder pemilik proyek |
| 2 | `00_PROJECT_OVERVIEW.md` | `docs/00_PROJECT_OVERVIEW.md` | 3.360 B | Identitas proyek, masalah, solusi (GSC vs Audit terpisah), sasaran & non-tujuan MVP, prinsip interpretasi data |
| 3 | `01_PRD.md` | `docs/01_PRD.md` | 4.952 B | Persona/role (`admin`, `seo_staff`, `management`), 9 ruang lingkup fitur, prioritas P0–P2, user stories, KPI produk |
| 4 | `02_SRS.md` | `docs/02_SRS.md` | 5.297 B | 21 Functional Requirements (`FR-001`–`FR-021`), NFR (security, reliability, performance, usability, maintainability), business rules, enum status |
| 5 | `03_SCOPE_ASSUMPTIONS.md` | `docs/03_SCOPE_ASSUMPTIONS.md` | 2.802 B | Fakta terkonfirmasi, asumsi kerja, informasi belum diketahui, out-of-scope MVP, matriks risiko & change control |
| 6 | `04_ARCHITECTURE.md` | `docs/04_ARCHITECTURE.md` | 3.197 B | Arsitektur Modular Monolith Laravel, komponen logis, 3 alur data utama, struktur folder `app/Services/`, background processing |
| 7 | `05_ERD.md` | `docs/05_ERD.md` | 2.745 B | 11 entitas inti + tabel standar Laravel, relasi 1:N, prinsip snapshot & deduplikasi GSC |
| 8 | `06_DATABASE_DICTIONARY.md` | `docs/06_DATABASE_DICTIONARY.md` | 9.082 B | Definisi kolom, tipe data, constraint, dan indeks untuk 11 tabel inti |
| 9 | `07_UML_DIAGRAMS.md` | `docs/07_UML_DIAGRAMS.md` | 1.595 B | Deskripsi Use Case, Activity (SEO Audit & Sitemap Import), dan Sequence (GSC OAuth & GSC Sync) |
| 10 | `08_SEO_RULES.md` | `docs/08_SEO_RULES.md` | 5.239 B | 6 kategori, 21 rule awal (total bobot = 100), rumus `coverage_pct` dan `seo_score`, score bands internal, versioning |
| 11 | `09_GSC_INTEGRATION.md` | `docs/09_GSC_INTEGRATION.md` | 4.848 B | OAuth 2.0 (`webmasters.readonly`), format properti, endpoint `searchAnalytics/query`, report presets, penanganan tanggal PT & metrik |
| 12 | `10_WORDPRESS_INTEGRATION.md` | `docs/10_WORDPRESS_INTEGRATION.md` | 3.946 B | Integrasi HTTP publik (tanpa plugin WP), sitemap index/urlset, aturan discovery, kontrol crawler aman, normalisasi URL, HTML parser |
| 13 | `11_UI_UX_GUIDELINE.md` | `docs/11_UI_UX_GUIDELINE.md` | 3.471 B | Design system Neobrutalism terkontrol (warna, border 2px, hard shadow, font, komponen, responsive, aksesibilitas, UI states wajib) |
| 14 | `12_SECURITY_AND_PRIVACY.md` | `docs/12_SECURITY_AND_PRIVACY.md` | 3.694 B | Threat model (11 ancaman utama), kebijakan allowlist & SSRF, robots.txt, OAuth security, privasi/retensi, incident response |
| 15 | `13_API_ROUTE_SPEC.md` | `docs/13_API_ROUTE_SPEC.md` | 3.042 B | Pendekatan Laravel web routes + Blade, matriks route & permission, contoh validasi, pola async job, konvensi error HTTP |
| 16 | `14_TESTING_PLAN.md` | `docs/14_TESTING_PLAN.md` | 3.182 B | Level testing (Unit, Feature, Integration, Security, UAT), 26 test case (`TC-001`–`TC-026`), scoring tests, GSC reconciliation, exit criteria |
| 17 | `15_IMPLEMENTATION_PLAN.md` | `docs/15_IMPLEMENTATION_PLAN.md` | 3.176 B | Rencana bertahap Sprint 0 sampai Sprint 11, Definition of Done, pembagian kerja AI agent |
| 18 | `16_AGENTS.md` | `docs/16_AGENTS.md` | 5.005 B | Aturan kerja AI coding agent, stack constraints, aturan crawler/GSC/SEO/UI, larangan shortcut, format laporan tugas |
| 19 | `17_REPORT_GUIDE.md` | `docs/17_REPORT_GUIDE.md` | 4.201 B | Panduan laporan magang BAB I–V, bukti yang dikumpulkan, narasi seminar, batasan akademik, etika & kerahasiaan |
| 20 | `18_DEVELOPMENT_SETUP.md` | `docs/18_DEVELOPMENT_SETUP.md` | 2.945 B | Prasyarat setup lokal, perintah create-project, daftar paket, contoh `.env`, queue/scheduler lokal, workflow test/build |
| 21 | `19_DEPLOYMENT_CHECKLIST.md` | `docs/19_DEPLOYMENT_CHECKLIST.md` | 1.862 B | Checklist produksi: environment, database/jobs, security, GSC, monitoring/backup, go-live |
| 22 | `Prompt-Master.md` | `docs/Prompt-Master.md` | 38.005 B | Panduan end-to-end (padanan `MASTER_PROMPT_SEO_TRACKER_FROM_START_TO_FINISH.md`) dengan tahapan PHASE 0–12 |

### 1.2 Dokumen Pendukung Tambahan yang Ditemukan

- `docs/20_GLOSSARY.md` — Glosarium 22 istilah teknis (SEO, GSC, CTR, SSRF, Idempotent, Coverage, dll.).
- `docs/START_HERE.txt` — Petunjuk singkat memulai dari `README.md`.
- `docs/CHANGELOG.md` — Catatan versi baseline v1.0 (7 Desember 2026).
- `docs/project-info.json` — Metadata JSON proyek dan inventaris file dokumentasi.
- `docs/SHA256SUMS.txt` — Checksum SHA-256 untuk 33 file dokumentasi baseline.
- `docs/references/SOURCES.md` — 6 tautan referensi teknis resmi (Laravel 13, GSC API, Google OAuth 2.0, WordPress XML Sitemaps).
- `docs/diagrams/` (7 file Mermaid): `architecture.mmd`, `erd.mmd`, `use-case.mmd`, `activity-seo-audit.mmd`, `activity-sitemap-import.mmd`, `sequence-gsc-oauth.mmd`, `sequence-gsc-sync.mmd`.

### 1.3 Dokumen yang Belum Ada (Catatan Penamaan)

- File `MASTER_PROMPT_SEO_TRACKER_FROM_START_TO_FINISH.md` tidak ditemukan dengan nama tersebut, namun isinya tersedia sebagai `docs/Prompt-Master.md`.
- File `docs/OPEN_ITEMS.md` dan `docs/DECISIONS.md` (disebut pada `Prompt-Master.md`) belum dibuat; dapat dibuat pada fase berikutnya jika disetujui.

---

## 2. Kondisi Workspace

| Aspek | Kondisi Saat Ini | Status |
|---|---|---|
| Direktori kerja | `C:\laragon\www\seo-monitoring` | Terverifikasi |
| Isi root workspace | Hanya folder `docs/` (belum ada aplikasi Laravel) | Bersih (greenfield) |
| Repository Git | **Belum diinisialisasi** (`fatal: not a git repository`) | Perlu `git init` di Phase 1 |
| Branch & status perubahan | Tidak tersedia (belum ada `.git`) | N/A |
| Aplikasi Laravel | **Belum terpasang** (`artisan`, `composer.json`, `package.json`, `app/`, `database/` belum ada) | Perlu instalasi di Phase 1 |
| Konfigurasi environment | `.env` dan `.env.example` belum ada | Aman (tidak ada secret) |
| File eksisting | 38 file/folder di dalam `docs/` utuh dan tidak dimodifikasi | Terjaga |

---

## 3. Kondisi Development Environment

Pemeriksaan dilakukan pada shell Windows PowerShell 5.1 serta direktori instalasi Laragon (`C:\laragon\bin\`).

### 3.1 Ringkasan Tooling & Versi

| Komponen | Kebutuhan Dokumentasi | Status di PATH Default | Ketersediaan di Laragon / Sistem | Status Kesiapan |
|---|---|---|---|---|
| **OS / Shell** | Lokal dev | Windows / PowerShell 5.1 | Aktif | Siap |
| **PHP** | `>= 8.3` | **Tidak ditemukan** (`PATH` menunjuk ke `C:\php-8.4.13-Win32-vs17-x64` yang tidak valid/tidak ada) | Tersedia di Laragon:<br>- **PHP 8.3.16** (`C:\laragon\bin\php\php-8.3.16-Win32-vs16-x64\php.exe`, ZTS)<br>- **PHP 8.4.5** (`C:\laragon\bin\php\php-8.4.5-nts-Win32-vs17-x64\php.exe`, NTS)<br>*(Legacy PHP 5.4 & 7.4 juga ada — jangan dipakai)* | **Perlu perbaikan PATH** |
| **Composer** | Terbaru (v2) | `C:\laragon\bin\composer\composer.bat` ada di PATH, **tetapi gagal dijalankan** karena `php` tidak ada di PATH | **Composer 2.8.4** (berfungsi saat dijalankan via PHP 8.3.16 Laragon) | **Siap setelah PHP masuk PATH** |
| **Laravel** | Laravel 13.x | Belum ada proyek | Akan dipasang via Composer pada Phase 1 | Belum terpasang |
| **MySQL / MariaDB** | MySQL | **Tidak ada di PATH** (`mysql` not recognized) | **MySQL 8.4.3** (`C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe`), namun proses **`mysqld` sedang tidak berjalan** | **Perlu start service Laragon & tambah ke PATH** |
| **Node.js** | Untuk Vite & aset | **v24.21.0** | Tersedia langsung di PATH | Siap |
| **NPM** | Untuk Vite & aset | **12.0.2** | Tersedia langsung di PATH | Siap |
| **Git** | Version control | **2.51.0.windows.1** | Tersedia langsung di PATH | Siap |

### 3.2 Pemeriksaan Ekstensi PHP (PHP 8.3.16 & PHP 8.4.5)

Kedua versi PHP (8.3.16 dan 8.4.5) di Laragon memiliki daftar ekstensi yang identik dan **memenuhi seluruh kebutuhan Laravel 13, MySQL, DOM/XML parsing, enkripsi, serta PDF/Excel**:

- **Wajib Laravel 13:** `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`, `pcre`, `PDO`, `session`, `tokenizer`, `xml` — **Semua AKTIF**.
- **Database & Testing:** `pdo_mysql`, `mysqli`, `mysqlnd`, `pdo_sqlite`, `sqlite3` — **Semua AKTIF**.
- **SEO Crawler, Sitemap XML & Reporting:** `libxml`, `SimpleXML`, `xmlreader`, `xmlwriter`, `xsl`, `gd`, `zip`, `zlib`, `bcmath`, `intl`, `sodium`, `exif` — **Semua AKTIF**.

### 3.3 Kesimpulan Kesiapan Environment

**Status: BELUM LANGSUNG SIAP (hanya butuh perbaikan konfigurasi PATH & menyalakan MySQL di Laragon).**  
Semua binary yang dibutuhkan (PHP 8.3.16 / 8.4.5 + seluruh ekstensi, Composer 2.8.4, MySQL 8.4.3, Node.js 24, npm 12, Git 2.51) **sudah terpasang di mesin lokal**, tetapi:
1. Entry PATH yang rusak (`C:\php-8.4.13-Win32-vs17-x64`) perlu diganti dengan folder PHP Laragon aktif (direkomendasikan `C:\laragon\bin\php\php-8.3.16-Win32-vs16-x64` atau `php-8.4.5-nts-Win32-vs17-x64`) agar perintah `php` dan `composer` langsung berfungsi.
2. Folder `C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin` disarankan ditambahkan ke PATH dan service MySQL perlu dijalankan melalui Laragon sebelum Phase 1.

---

## 4. Hasil Validasi Arsitektur

Seluruh rancangan arsitektur pada `04_ARCHITECTURE.md`, `05_ERD.md`, `10_WORDPRESS_INTEGRATION.md`, `11_UI_UX_GUIDELINE.md`, dan `diagrams/architecture.mmd` telah divalidasi:

| Komponen Arsitektur | Rancangan Dokumentasi | Hasil Validasi |
|---|---|---|
| **Aplikasi Utama** | Laravel 13 Modular Monolith (Controller tipis, Form Request, Policy, Model, Service/Action, Job, Rule classes) | **Valid & Konsisten** — sederhana, mudah dipelihara, tanpa microservices/SPA tambahan |
| **Sumber Artikel WordPress** | HTTP publik + XML Sitemap (`sitemap index` & `urlset`) tanpa plugin WP wajib; WP REST API opsional P2 | **Valid & Konsisten** — read-only terhadap situs publik, tidak mengubah konten WordPress |
| **Sumber Data Performa** | Google Search Console API resmi (`Sites: list` & `Search Analytics: query`) via OAuth 2.0 read-only | **Valid & Konsisten** — terpisah secara konseptual & skema database dari SEO Audit |
| **Database** | MySQL (11 tabel inti + tabel standar Laravel: `sessions`, `jobs`, `job_batches`, `failed_jobs`, `cache`, `password_reset_tokens`) | **Valid secara konsep**, dengan **1 catatan perbaikan wajib** pada unique index `articles.normalized_url` (lihat Bagian 6) |
| **Pemrosesan Panjang (Queue)** | Laravel Queue (`database` driver untuk MVP) untuk `RunSeoAuditJob`, `ImportSitemapJob`, `SyncGscPerformanceJob` | **Valid & Konsisten** — non-blocking HTTP request, retry/backoff terbatas |
| **Penjadwalan (Scheduler)** | Laravel Scheduler hanya men-dispatch Job (sinkronisasi GSC berkala & audit terjadwal jika diaktifkan) | **Valid & Konsisten** — pekerjaan berat tetap berjalan di queue worker |
| **Frontend & UI** | Laravel Blade + Bootstrap 5 (fondasi komponen/grid) + Custom CSS Neobrutalism + Chart.js (tanpa React/Vue/Livewire) | **Valid & Konsisten** — ringan, terintegrasi penuh dengan Vite & server-side rendering |
| **Pemisahan Data** | `audits` / `seo_score` (internal rule-based) dipisahkan tegas dari `gsc_performance_rows` (data resmi Google) | **Valid & Konsisten** — menghindari kesalahan interpretasi skor |

---

## 5. Daftar Dependency yang Dibutuhkan

Sesuai `18_DEVELOPMENT_SETUP.md` dan `Prompt-Master.md`, pemasangan dependency dilakukan **bertahap** sesuai fase agar tidak membebani proyek di awal dan setiap paket diverifikasi kompatibilitasnya terhadap Laravel 13 dan PHP 8.3+.

### 5.1 Backend (Composer / PHP)

| Paket | Fase Pemasangan | Kegunaan | Catatan Verifikasi |
|---|---|---|---|
| `laravel/framework` (`^13.0`) | Phase 1 | Framework utama | Memerlukan PHP >= 8.3 |
| `laravel/pint` (dev) | Phase 1 | Code formatter standar Laravel | Bawaan starter Laravel |
| `phpunit/phpunit` (dev) | Phase 1 | Unit, Feature, dan Security tests | Pilih satu (PHPUnit atau Pest; jangan pasang keduanya) |
| `symfony/dom-crawler` & `symfony/css-selector` | Phase 5 | Parsing HTML halaman WordPress | Alternatif aman atas `DOMDocument` mentah; pilih satu pendekatan utama |
| `google/apiclient` | Phase 8 | Google OAuth 2.0 & Search Console API (`Sites`, `SearchAnalytics`) | Verifikasi versi kompatibel PHP 8.3/8.4 & pertimbangkan `google/apiclient-services` cleanup task untuk mengurangi ukuran vendor |
| `barryvdh/laravel-dompdf` | Phase 10 | Export laporan PDF | Verifikasi dukungan Laravel 13 sebelum install |
| `maatwebsite/excel` *(atau alternatif `openspout/openspout` / `phpoffice/phpspreadsheet`)* | Phase 10 | Export laporan Excel (XLSX) & import CSV | **Perlu verifikasi kompatibilitas Laravel 13** pada saat Phase 10; jika belum mendukung Laravel 13, gunakan `phpoffice/phpspreadsheet` atau `openspout/openspout` secara langsung |
| `larastan/larastan` *(opsional dev)* | Phase 11 | Static analysis | Ditambahkan setelah fondasi proyek stabil |

### 5.2 Frontend (NPM / Vite)

| Paket | Fase Pemasangan | Kegunaan | Catatan |
|---|---|---|---|
| `vite` & `laravel-vite-plugin` | Phase 1 | Bundling aset CSS/JS | Bawaan proyek Laravel |
| `bootstrap` (`^5.3`) & `@popperjs/core` | Phase 1 | Komponen struktural & grid responsif | Tampilan default dioverride Custom CSS Neobrutalism |
| `chart.js` | Phase 3 / Phase 9 | Grafik tren GSC & ringkasan dashboard | Wajib menyertakan label, periode, sumber data, dan tabel alternatif |
| Font (`Plus Jakarta Sans` atau `Space Grotesk`) | Phase 1 | Tipografi Neobrutalism | Pilih **satu** keluarga utama (self-hosted via `@fontsource` atau lokal agar tidak bergantung CDN eksternal) |

*Catatan: Tidak memasang React, Vue, Inertia, Livewire, Tailwind (kecuali eksplisit dibutuhkan — dokumentasi menetapkan Bootstrap 5 + Custom CSS), atau headless browser.*

---

## 6. Masalah atau Konflik Dokumentasi yang Ditemukan

Hasil pemeriksaan silang terhadap 22 dokumen utama dan 7 diagram menemukan beberapa inkonsistensi dan celah spesifikasi yang perlu dicatat dan diselesaikan sebelum implementasi modul terkait:

### 6.1 Konflik / Masalah Teknis Kritis

1. **Batas Panjang Unique Index MySQL pada `articles.normalized_url` (`06_DATABASE_DICTIONARY.md`):**
   - Dokumen menetapkan `normalized_url VARCHAR(2048) unique`.
   - Pada MySQL 8.4 dengan charset `utf8mb4` (4 byte/karakter), batas maksimal key InnoDB adalah **3072 byte** (~768 karakter). Membuat `UNIQUE INDEX` langsung pada `VARCHAR(2048)` akan gagal dengan error `SQLSTATE[42000]: 1071 Specified key was too long`.
   - Menariknya, dokumen sudah memitigasi masalah serupa pada `gsc_performance_rows` menggunakan `property_hash CHAR(64)`, namun belum menerapkannya pada `articles`.
   - **Rekomendasi resolusi:** Tambahkan kolom `normalized_url_hash CHAR(64) UNIQUE` (SHA-256 dari `normalized_url`) pada tabel `articles`, sedangkan `normalized_url` tetap `VARCHAR(2048)` tanpa unique index langsung.

2. **Kolom `property_hash` dan `data_state` pada `gsc_performance_rows` (`06_DATABASE_DICTIONARY.md`):**
   - Catatan di bawah tabel `gsc_performance_rows` merekomendasikan unique index menggunakan `property_hash CHAR(64)`, tetapi kolom `property_hash` belum tercantum pada daftar kolom tabel tersebut.
   - Selain itu, `gsc_sync_runs` menyimpan `data_state` (`final` / `all`), sedangkan `gsc_performance_rows` tidak memiliki kolom `data_state`. Jika pengguna menyinkronkan periode yang sama dalam mode `all` lalu `final`, perlu dipastikan apakah baris `all` memang dimaksudkan untuk ditimpa (`upsert`) oleh `final`, atau dipisahkan dalam key.

3. **Status `blocked` untuk Halaman yang Diblokir `robots.txt` (`02_SRS.md` & `diagrams/activity-seo-audit.mmd` vs `06_DATABASE_DICTIONARY.md`):**
   - `02_SRS.md` Bagian 5 dan `activity-seo-audit.mmd` menyatakan halaman yang diblokir `robots.txt` dicatat sebagai `blocked / not audited`.
   - Namun daftar enum `audits.status` di `02_SRS.md` Bagian 6 dan `06_DATABASE_DICTIONARY.md` hanya memuat: `queued`, `running`, `completed`, `partial`, `failed`, `cancelled` (tidak ada `blocked`).
   - **Rekomendasi resolusi:** Tambahkan status `blocked` pada enum `audits.status` atau tetapkan standar `status = failed` dengan `error_code = ROBOTS_BLOCKED` (lebih jelas jika `blocked` dipisahkan dari error jaringan).

### 6.2 Konflik Hak Akses & Route

4. **Hak Akses Arsip Artikel oleh `seo_staff` (`01_PRD.md` vs `13_API_ROUTE_SPEC.md`):**
   - `01_PRD.md` (Bagian 3 & 4.2) menyatakan `SEO Staff` mengelola artikel termasuk *tambah/edit/arsip artikel*.
   - `13_API_ROUTE_SPEC.md` (Bagian 2) membatasi `DELETE /articles/{article}` (Arsip artikel) hanya untuk `admin`.
   - **Perlu konfirmasi:** Apakah `seo_staff` diperbolehkan mengarsipkan artikel atau khusus `admin`.

5. **Route yang Disebut di PRD / GSC / Prompt-Master tetapi Belum Tercantum di `13_API_ROUTE_SPEC.md`:**
   - `/google/properties` (pemilihan properti GSC) & `/google/test` (test connection).
   - `/google/sync-runs` (riwayat sinkronisasi GSC).
   - `/audits/compare` (perbandingan 2 snapshot audit).
   - Endpoint batch audit terbatas (disebut di `00_PROJECT_OVERVIEW.md` & `01_PRD.md`).
   - `/profile` (profil pengguna di `01_PRD.md` 4.1).
   - Halaman monitoring `activity_logs` & status queue/failed jobs (disebut di `Prompt-Master.md` modul 16–17).
   - Klarifikasi middleware `/google/callback`: wajib tetap berada di bawah autentikasi + otorisasi `admin` selain validasi `OAuth state`.

### 6.3 Inkonsistensi Minor & Struktur Rencana Kerja

6. **Perbedaan Penomoran & Urutan Fase (`15_IMPLEMENTATION_PLAN.md` vs `Prompt-Master.md`):**
   - `15_IMPLEMENTATION_PLAN.md` memakai **Sprint 0–11** (UI Neobrutalism di Sprint 4, setelah Article & Sitemap).
   - `Prompt-Master.md` memakai **PHASE 0–12** (UI foundation & semua migration inti dibuat lebih awal di Phase 1–3, lalu Article + Sitemap digabung di Phase 4).
   - **Rekomendasi:** Menggunakan struktur **PHASE 1–12** yang memetakan 1-ke-1 dengan deliverables Sprint 0–11 agar setiap fase bisa langsung diuji secara visual dan fungsional sejak awal.

7. **Perbedaan Minor ERD (`05_ERD.md` vs `diagrams/erd.mmd`):**
   - `diagrams/erd.mmd` menyertakan relasi `USERS ||--o{ APPLICATION_SETTINGS : updates` (sesuai `updated_by` di kamus data), sedangkan snippet Mermaid di `05_ERD.md` tidak menampilkannya.
   - `05_ERD.md` tidak menampilkan relasi langsung `GSC_CONNECTIONS ||--o{ GSC_PERFORMANCE_ROWS` meskipun `06_DATABASE_DICTIONARY.md` memiliki FK `connection_id` di `gsc_performance_rows`.

8. **Ambang Batas & Severity Rule SEO (`08_SEO_RULES.md`):**
   - Total bobot 21 rule sudah tepat = **100** (25 + 20 + 15 + 10 + 10 + 20).
   - Namun dokumen belum merinci: (a) skor parsial pasti untuk status `warning` tiap rule, (b) pemetaan `severity` (`critical`/`high`/`medium`/`low`) per rule ketika memicu `seo_issues`, dan (c) edge case `coverage_pct < 80%`: jika `focus_keyword` kosong (bobot 15 N/A → coverage 85%) dan artikel tidak memiliki gambar (`IMAGE_ALT` 7 + `IMAGE_DIMENSIONS` 3 N/A → coverage 75%), artikel valid tanpa gambar akan terlabeli *provisional*. Perlu disepakati definisi perilaku N/A pada gambar & threshold `coverage_pct`.

9. **Sinkronisasi Metadata Dokumentasi:**
   - `docs/Prompt-Master.md` belum terdaftar pada `docs/project-info.json` dan `docs/SHA256SUMS.txt`.

---

## 7. Risiko Teknis dan Keamanan

### 7.1 Hasil Review Keamanan Rancangan

| Area Keamanan | Kontrol dalam Rancangan | Risiko & Catatan Implementasi |
|---|---|---|
| **Google OAuth 2.0** | Scope minimum `webmasters.readonly`, `state` acak sekali pakai terikat session, exact redirect URI, tanpa meminta password Google | Pastikan verifikasi `state` menggunakan `hash_equals()`, callback wajib autentikasi `admin`, dan token hanya ditukar server-side. |
| **Enkripsi Token** | `gsc_connections.encrypted_token` dienkripsi server-side (`APP_KEY` / Laravel Crypt); client secret hanya di `.env` | Jangan pernah men-serialize model `GscConnection` mentah ke Blade/JSON (`$hidden = ['encrypted_token']`); redact token/header `Authorization` dari semua log dan exception handler. |
| **Crawler Domain Allowlist** | Daftar host dikonfigurasi admin; exact host match / boundary validation (dilarang `endsWith()` naif) | Validasi ulang URL pada 3 titik: Form Request saat input/import, sebelum dispatch job, dan di dalam HTTP client tepat sebelum koneksi dibuka. |
| **SSRF & DNS Rebinding** | Tolak skema non-HTTP(S), port selain 80/443, IPv4/IPv6 private, loopback, link-local, multicast, reserved, CGNAT (`100.64.0.0/10`), dan metadata cloud (`169.254.169.254`, dll.) | **Risiko tinggi:** Validasi DNS sebelum request saja rentan *DNS rebinding* (TOCTOU). Solusi teknis: resolve IP terlebih dahulu, validasi seluruh IP, lalu gunakan `CURLOPT_RESOLVE` pada Guzzle/cURL untuk melakukan **IP pinning** ke IP yang sudah tervalidasi. |
| **Redirect Validation** | Maksimum redirect (default 5), validasi ulang host allowlist + DNS/IP di setiap hop | Wajib menonaktifkan auto-redirect bawaan HTTP client (`allow_redirects => false`) dan menangani setiap hop redirect secara manual melalui validator SSRF yang sama. |
| **XML / XXE (Sitemap)** | Parser XML aman, nonaktifkan DTD & external entities, batas ukuran/kedalaman/jumlah URL | Gunakan `LIBXML_NONET`, tolak payload yang memuat `<!DOCTYPE` atau `<!ENTITY` sebelum di-parse, dan batasi ukuran stream body sebelum dibaca seluruhnya ke memori. |
| **Input & Output Validation** | Form Request, Eloquent binding, Blade escaping, sanitasi export | Tambahkan sanitasi *spreadsheet formula injection* (prefix karakter `=`, `+`, `-`, `@`, tab, CR) saat export CSV/Excel; hati-hati saat merender title/query GSC di Blade & Chart.js (jangan gunakan `{!! !!}`). |
| **Auth & Authorization** | Session auth Laravel, tanpa registrasi publik, role middleware + Policy, blokir akun nonaktif (`is_active = false`), rate limiting login | Pastikan perubahan status `is_active = false` oleh admin juga memblokir request sesi yang masih aktif melalui middleware check. |
| **Queue & Scheduler Security** | Queue worker terpisah, timeout, max tries/backoff, scheduler hanya dispatch job | Pastikan payload Job hanya menyimpan ID (bukan token/HTML); jangan log isi response body HTML penuh pada `failed_jobs` atau `laravel.log`. |

### 7.2 Risiko Teknis Lingkungan & Dependensi

1. **PATH PHP/MySQL Windows:** Saat ini `php` dan `mysql` belum tersedia di PATH sistem, dan `mysqld` tidak aktif. Risiko gagal menjalankan `composer`, `artisan`, atau `phpunit` sebelum PATH diperbaiki.
2. **Kompatibilitas Package dengan Laravel 13:** Paket pihak ketiga seperti `maatwebsite/excel` atau `barryvdh/laravel-dompdf` perlu diverifikasi dukungannya terhadap Laravel 13 dan PHP 8.3/8.4 saat fase masing-masing tiba.
3. **Keterbatasan Crawler HTML Statis:** Halaman WordPress yang mengandalkan *client-side JavaScript rendering* tidak akan terbaca penuh oleh HTTP fetcher statis (sudah dicatat sebagai batasan MVP).
4. **Keterbatasan GSC API:** Data GSC memiliki jeda (*latency* 2–3 hari), batas *row truncation*, dan menggunakan zona waktu Pacific Time (PT); UI wajib menampilkan label tanggal/sumber dan membedakan data kosong vs belum sinkronisasi vs error.

---

## 8. Informasi yang Masih Perlu Dikonfirmasi

### 8.1 Data Perusahaan (Gunakan Placeholder Sampai Tersedia — Jangan Kirim Secret ke Chat)

- `[COMPANY_NAME]`: Nama resmi perusahaan (untuk branding laporan & User-Agent crawler).
- `[WEBSITE_DOMAIN]`: Domain resmi WordPress beserta daftar host/subdomain allowlist (misal `example.com`, `www.example.com`).
- `[SITEMAP_URL]`: URL sitemap aktual yang digunakan WordPress perusahaan (`/wp-sitemap.xml`, `/sitemap_index.xml`, atau lainnya).
- `[GSC_PROPERTY]`: Nilai properti GSC persis seperti di API (`https://.../` atau `sc-domain:...`).
- Kredensial Google OAuth (`GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`): **disiapkan langsung di `.env` lokal/server saat Phase 8, tidak dibagikan di chat atau Git**.
- Kebijakan retensi data (berapa lama menyimpan snapshot audit, baris performa GSC, dan activity log) serta jadwal sinkronisasi berkala yang diinginkan perusahaan.
- Target environment deployment (server/hosting staging & production).

### 8.2 Keputusan Teknis yang Perlu Dikonfirmasi Sebelum Phase 1

1. **Versi PHP lokal:** Apakah kita menggunakan **PHP 8.3.16** atau **PHP 8.4.5** dari Laragon sebagai standar pengembangan? *(Rekomendasi: PHP 8.3.16 untuk kompatibilitas paket paling matang, atau PHP 8.4.5 jika diinginkan versi terbaru).*
2. **Lokasi instalasi Laravel:** Apakah proyek Laravel 13 dipasang langsung di root `C:\laragon\www\seo-monitoring\` (berdampingan dengan folder `docs/` dan `PROJECT_DISCOVERY_REPORT.md`) lalu diinisialisasi sebagai repository Git?
3. **Acuan urutan fase:** Apakah kita mengikuti urutan **PHASE 1–12** (menggabungkan struktur `Prompt-Master.md` dan checklist `15_IMPLEMENTATION_PLAN.md`)?
4. **Resolusi konflik spesifikasi:**
   - Menambahkan `normalized_url_hash CHAR(64) UNIQUE` pada `articles` dan `property_hash CHAR(64)` pada `gsc_performance_rows` untuk memenuhi batas panjang indeks MySQL `utf8mb4`.
   - Hak arsip artikel (`DELETE /articles/{article}`): khusus `admin` atau boleh juga `seo_staff`?
   - Status audit saat diblokir `robots.txt`: menambahkan enum `blocked` pada `audits.status` atau memakai `failed` + `error_code = ROBOTS_BLOCKED`?
   - Pilihan font utama Neobrutalism: **Plus Jakarta Sans** atau **Space Grotesk**?

---

## 9. Rekomendasi Urutan Pekerjaan Selanjutnya

Setelah laporan PHASE 0 ini ditinjau dan environment lokal (PATH PHP/MySQL + service MySQL Laragon) diaktifkan, urutan pekerjaan yang direkomendasikan adalah:

1. **Persiapan Environment Lokal (Prasyarat sebelum Phase 1):**
   - Tambahkan PHP Laragon (`php-8.3.16` atau `php-8.4.5`) dan `mysql-8.4.3\bin` ke PATH sistem (atau jalankan lewat Laragon Terminal), hapus entry PATH PHP yang tidak valid (`C:\php-8.4.13-Win32-vs17-x64`), lalu aktifkan service MySQL di Laragon dan buat database `seo_tracker`.
2. **PHASE 1 — Project Foundation & Auth Base (Sprint 0 + awal Sprint 1):**
   - Inisialisasi Git (`git init`, `.gitignore` ketat agar `.env` tidak pernah ter-commit).
   - Instalasi Laravel 13 di workspace, konfigurasi MySQL & timezone `Asia/Jakarta`, buat `.env.example` dan `config/seo.php`.
   - Instalasi Bootstrap 5 + Vite + design tokens Neobrutalism (CSS kustom) + autentikasi session aman (login/logout, blokir user nonaktif, rate limit login, tanpa registrasi publik).
3. **PHASE 2 — Database Schema & Authorization (Sprint 1 akhir):**
   - Buat seluruh 11 migration inti (+ tabel queue/session/cache Laravel) sesuai `06_DATABASE_DICTIONARY.md` dengan perbaikan `normalized_url_hash` & `property_hash`, Models, Enums, Policies/Middleware (`admin`, `seo_staff`, `management`), Factory, dan Demo Seeder.
4. **PHASE 3 — UI Shell Neobrutalism & Dashboard Awal (Sprint 4 dipindah lebih awal):**
   - Sidebar, topbar (dengan indikator status GSC), komponen reusable (card, button, table, form, badge, alert, modal), responsive breakpoints, serta empty/loading/error states.
5. **PHASE 4 — Article Management, CSV Import & WordPress Sitemap Import (Sprint 2 & 3):**
   - URL normalizer, domain allowlist settings, CRUD artikel, CSV import, dan XML sitemap importer (dengan proteksi XXE & batas aman).
6. **PHASE 5 — Secure Crawler & HTML Parser (Sprint 5):**
   - Implementasi kontrol SSRF penuh (allowlist, IPv4/IPv6 filter, redirect per-hop, DNS/IP pinning `CURLOPT_RESOLVE`, `robots.txt`, limit ukuran/timeout) + DOM parser + unit/security tests ketat.
7. **PHASE 6 — SEO Rule Engine, Scoring & Audit Snapshot (Sprint 6):**
   - 21 modular SEO rules (bobot 100), scoring + coverage + `scoring_version`, `RunSeoAuditJob`, penyimpanan snapshot & generate issues dalam DB transaction.
8. **PHASE 7 — SEO Issues Workflow & Audit History/Comparison (Sprint 7):**
   - Manajemen status issue + `seo_issue_histories`, daftar snapshot audit, dan perbandingan antar snapshot.
9. **PHASE 8 — Google OAuth 2.0 & GSC Property Selection (Sprint 8):**
   - Flow OAuth read-only (`webmasters.readonly`), validasi state, enkripsi token, Sites API, pilih properti, test connection, reconnect/disconnect (diuji dengan mock sampai kredensial perusahaan siap).
10. **PHASE 9 — GSC Sync & Performance Dashboard (Sprint 9):**
    - Search Analytics report presets, pagination `startRow`, canonical `dimensions_hash`, idempotent upsert, `gsc_sync_runs`, Chart.js, agregasi CTR & position yang akurat.
11. **PHASE 10 — Reporting (PDF/Excel) & Automation (Sprint 10):**
    - Export PDF & Excel terfilter (dengan proteksi formula injection), scheduled sync, dan monitoring queue/failed jobs.
12. **PHASE 11 & 12 — Security Hardening, UAT, Deployment Readiness & Laporan Magang (Sprint 11):**
    - Audit keamanan menyeluruh, pengujian penuh (`TC-001`–`TC-026`), pembaruan dokumentasi aktual, panduan pengguna, dan bukti laporan magang (`REPORT_EVIDENCE.md`).

---

*Laporan ini dihasilkan secara objektif berdasarkan pemeriksaan aktual terhadap workspace, binary lokal, dan seluruh dokumentasi proyek. Belum ada perubahan kode aplikasi, migrasi database, koneksi OAuth, maupun crawling yang dijalankan pada PHASE 0 ini.*
