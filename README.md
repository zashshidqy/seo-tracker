# SEO TRACKER — Google Search Performance & Article SEO Audit System

Aplikasi web internal perusahaan berbasis **Laravel 13** untuk memantau performa pencarian artikel website WordPress melalui **Google Search Console API** serta menjalankan **pemeriksaan SEO berbasis aturan internal** terhadap halaman artikel yang diizinkan.

> **Prinsip Data & Keamanan:**
> - **SEO Score** adalah skor internal berbasis aturan aplikasi, **bukan skor resmi Google** dan bukan jaminan/prediksi ranking.
> - Data performa **Google Search Console** dan hasil **SEO Audit** dipisahkan secara konseptual maupun di skema database.
> - Aplikasi berdiri terpisah dan **bukan plugin WordPress** (hanya membaca halaman publik & sitemap secara *read-only*, tidak mengubah konten WordPress).

---

## Tujuan Proyek

1. Menyatukan pemantauan performa pencarian Google Search Console (clicks, impressions, CTR, average position) dan audit teknis SEO halaman artikel dalam satu aplikasi internal.
2. Mengurangi pemeriksaan manual berulang terhadap elemen SEO halaman (metadata, heading, gambar, tautan, canonical, robots, sitemap).
3. Menyediakan riwayat snapshot audit yang dapat dibandingkan dan pengelolaan *SEO Issues* yang terstruktur.
4. Menyediakan laporan PDF/Excel yang dapat diverifikasi untuk kebutuhan operasional dan laporan magang.

---

## Fitur

### Sudah Tersedia & Terverifikasi (PHASE 1 — Foundation)
- **Autentikasi Internal Aman:** Login dan logout berbasis session Laravel tanpa registrasi publik, proteksi rate limiting (5 percobaan/menit per email+IP + throttle route), dan pemblokiran akun nonaktif (`is_active = false`) saat login maupun sesi aktif.
- **Struktur Role & Otorisasi Dasar:** Enum role (`admin`, `seo_staff`, `management`), helper model `User`, serta middleware server-side `active` dan `role`.
- **Profil & Keamanan Akun:** Halaman profil pengguna aktif dan perubahan password tervalidasi (`current_password`).
- **Manajemen Akun CLI:** Perintah `php artisan app:create-user` untuk membuat akun internal secara aman tanpa hardcode kredensial produksi.
- **Fondasi UI Neobrutalism:** Layout responsif berbasis Blade + Bootstrap 5 + Custom Neobrutalism CSS (sidebar drawer, topbar, status GSC jujur *Belum Terhubung*, empty state tanpa metrik palsu, halaman error `403`).
- **Konfigurasi Terpusat:** `config/seo.php` dan placeholder Google OAuth scope `webmasters.readonly` di `config/services.php`.

### Dalam Pengembangan / Roadmap (PHASE 2–12)
- **PHASE 2:** Skema database inti (10 tabel domain), Models, Policies, Activity Logs, dan User Management.
- **PHASE 3:** Komponen Blade UI reusable & state lengkap (loading, empty, error, partial).
- **PHASE 4:** Article Management (CRUD, URL normalizer, domain allowlist settings), CSV Import, dan WordPress Sitemap Import (XML XXE-safe).
- **PHASE 5:** Secure HTTP Crawler (allowlist, filter IPv4/IPv6 SSRF, validasi redirect per-hop, DNS/IP pinning, `robots.txt`) & HTML Parser.
- **PHASE 6:** SEO Rule Engine (21 rule modular, total bobot 100), perhitungan score + coverage, dan penyimpanan audit snapshot.
- **PHASE 7:** SEO Issues workflow (`open`, `in_progress`, `resolved`, `ignored`), riwayat issue, dan perbandingan audit.
- **PHASE 8:** Google OAuth 2.0 (`webmasters.readonly`), enkripsi token server-side, dan pemilihan properti GSC.
- **PHASE 9:** Sinkronisasi GSC Search Analytics (idempotent upsert, paginasi `startRow`) dan Performance Dashboard dengan Chart.js.
- **PHASE 10:** Export laporan PDF & Excel (aman dari *spreadsheet formula injection*) serta otomatisasi scheduler & monitoring queue.
- **PHASE 11–12:** Hardening keamanan, UAT, kesiapan deployment, dan dokumentasi final laporan magang.

---

## Technology Stack

- **Backend:** PHP 8.3+ (terverifikasi PHP 8.3.16), Laravel 13 (`v13.45.0`)
- **Database:** MySQL 8.4+ (`utf8mb4_unicode_ci`)
- **Frontend:** Laravel Blade, Bootstrap 5.3, Custom Neobrutalism CSS (`Plus Jakarta Sans` & Bootstrap Icons), JavaScript (Vite 7), Chart.js *(pada fase dashboard GSC)*
- **Background Processing:** Laravel Queue (`database` driver untuk MVP) & Laravel Scheduler
- **Testing & Code Quality:** PHPUnit 12, Laravel Pint

---

## Gambaran Arsitektur Aplikasi

SEO TRACKER menerapkan arsitektur **Laravel Modular Monolith** (tanpa microservices atau SPA framework terpisah):
- **Presentation Layer:** Blade views, Bootstrap 5 sebagai fondasi struktural, dan `resources/css/neobrutalism.css`.
- **Application Layer:** Thin Controllers, Form Requests, Middleware/Policies, dan Queued Jobs.
- **Domain Services Layer (`app/Services/`):** Pemisahan tanggung jawab untuk Article/Sitemap Import, SEO Crawler/Parser/Rules/Scoring, Google OAuth/Search Console, dan Reporting.
- **Infrastructure Layer:** MySQL, Laravel Queue, Laravel Scheduler, HTTP Client, dan Filesystem.
- **External Integrations:** Halaman publik & sitemap WordPress (HTTP) serta Google Search Console API (OAuth 2.0 read-only).

Dokumentasi teknis lengkap tersedia di folder [`docs/`](docs/README.md), termasuk [`04_ARCHITECTURE.md`](docs/04_ARCHITECTURE.md), [`05_ERD.md`](docs/05_ERD.md), [`06_DATABASE_DICTIONARY.md`](docs/06_DATABASE_DICTIONARY.md), [`docs/OPEN_ITEMS.md`](docs/OPEN_ITEMS.md), dan [`docs/DECISIONS.md`](docs/DECISIONS.md).

---

## Persyaratan Sistem (Requirements)

- **PHP** `>= 8.3` dengan ekstensi: `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`, `pcre`, `PDO`, `pdo_mysql`, `pdo_sqlite`, `session`, `tokenizer`, `xml`, `libxml`, `gd`, `zip`, `intl`, `sodium`.
- **Composer** `2.x`
- **MySQL** `8.0+` (atau MariaDB yang kompatibel)
- **Node.js** `20+` & **npm** `10+`
- **Git** `2.x`

---

## Panduan Instalasi

```powershell
# 1. Clone repository (private)
git clone https://github.com/zashshidqy/seo-tracker.git
cd seo-tracker

# 2. Pasang dependency PHP dan frontend
composer install
npm install
```

> **Catatan Windows / Laragon:** Jika `php` dan `mysql` belum berada di PATH global Windows, jalankan perintah melalui **Laragon Terminal** atau tambahkan PATH pada sesi PowerShell:
> ```powershell
> $env:PATH = "C:\laragon\bin\php\php-8.3.16-Win32-vs16-x64;C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin;" + $env:PATH
> ```

---

## Pengaturan Environment

Salin file contoh environment dan buat `APP_KEY`:

```powershell
copy .env.example .env
php artisan key:generate
```

Sesuaikan variabel pada `.env` (file `.env` otomatis diabaikan Git dan **tidak boleh** di-commit):
- `APP_NAME="SEO TRACKER"`, `APP_URL`, `APP_TIMEZONE=Asia/Jakarta`
- `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE=seo_tracker`, `DB_USERNAME`, `DB_PASSWORD`
- `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` *(diisi secara privat saat integrasi GSC aktif)*
- `SEO_ALLOWED_HOSTS`, `SEO_SITEMAP_URL`, dan batas crawl (`SEO_CRAWL_*`)

---

## Pengaturan Database

1. Pastikan layanan MySQL aktif, lalu buat database:
   ```sql
   CREATE DATABASE IF NOT EXISTS seo_tracker CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
2. Jalankan migrasi:
   ```powershell
   php artisan migrate
   ```
3. Buat akun pengguna internal awal secara aman:
   ```powershell
   php artisan app:create-user --name="Administrator" --email="admin@perusahaan.com" --role=admin
   ```
4. *(Opsional — hanya untuk environment `local`)* Isi `SEO_LOCAL_DEMO_PASSWORD` di `.env` lokal terlebih dahulu, lalu jalankan seeder demo lokal (jika kosong atau di `production`, seeder tidak membuat akun demo):
   ```powershell
   php artisan db:seed
   ```

---

## Menjalankan Aplikasi

```powershell
# Build aset produksi
npm run build

# Jalankan development server Laravel
php artisan serve
```

Untuk mode pengembangan frontend dengan hot-reload:

```powershell
npm run dev
```

---

## Pengaturan Queue

Proses audit SEO, import sitemap besar, dan sinkronisasi GSC berjalan secara asynchronous melalui **Laravel Queue** (`QUEUE_CONNECTION=database` untuk MVP). Jalankan queue worker di terminal terpisah (atau Supervisor di server produksi):

```powershell
php artisan queue:work database --queue=default --tries=3 --timeout=180 --sleep=3
```

---

## AI SEO Assistant & AI Credits Dashboard (Google Gemini API)

Modul **AI SEO Assistant** (`/ai-seo-assistant`) dan **AI Usage & Credits** (`/ai-usage`, admin: `/ai-usage/admin`) bersifat **opt-in dan privacy-first**. Seluruh fitur AI nonaktif secara default dan **tidak pernah** mengubah SEO Score internal maupun memodifikasi WordPress secara otomatis.

### 1. Setup Gemini API Key
1. Buat atau pilih project pada [Google AI Studio](https://aistudio.google.com/), lalu buat API key baru.
2. Tambahkan variabel berikut pada `.env` server (jangan pernah commit `.env` atau menaruh API key di frontend/log/DB):
   ```env
   GEMINI_API_KEY="isi-api-key-server-only"
   GEMINI_MODEL=gemini-2.5-flash
   AI_FEATURE_ENABLED=true
   AI_DATA_SHARING_APPROVED=false
   AI_MAX_REQUESTS_PER_USER_PER_DAY=5
   AI_MAX_INPUT_CHARS=8000
   AI_MAX_OUTPUT_TOKENS=800
   AI_TIMEOUT_SECONDS=30
   ```
3. Gunakan model Flash yang tersedia di project Google AI Studio Anda (model dapat diubah kapan saja melalui `GEMINI_MODEL` atau panel `/ai-usage/admin`).

### 2. Privacy Gate & Free Tier Limitation
- `AI_DATA_SHARING_APPROVED` bernilai `false` secara default. Sebelum perusahaan menyetujui pengiriman ringkasan artikel ke Google Gemini API, sistem menampilkan status **Consent Required** dan memblokir seluruh request keluar.
- Pada **Gemini Free Tier**, prompt dan respons dapat ditinjau manusia serta digunakan Google untuk meningkatkan produk/model. Jangan mengirim data sensitif perusahaan tanpa persetujuan resmi atau pertimbangkan beralih ke Paid Tier.
- Pengiriman query GSC sebagai konteks bersifat **OFF secara default** dan memerlukan centang persetujuan eksplisit pengguna pada setiap analisis.

### 3. Internal AI Credits vs Gemini Provider Limits
- **Internal AI Credits (SEO TRACKER):** Batas pemakaian internal default **5 analisis sukses tanpa cache per user per hari** (reset pukul `00:00` `Asia/Jakarta`). Cache hit (valid 24 jam) dan request gagal/429 **tidak mengurangi kredit**. Admin dapat mengubah kuota default maupun override per pengguna di `/ai-usage/admin` (tercatat di `activity_logs`).
- **Gemini Provider Usage:** Google Gemini tidak menggunakan dompet kredit, melainkan rate limit per project (**RPM**, **TPM**, **RPD**). Periksa batas aktual project Anda di [Google AI Studio Rate Limits](https://aistudio.google.com/rate-limit).

### 4. Troubleshooting & Menonaktifkan AI
- **Consent Required:** Aktifkan `AI_DATA_SHARING_APPROVED=true` di `.env` atau centang persetujuan di `/ai-usage/admin` setelah disetujui perusahaan.
- **HTTP 429 (Rate Limited):** Batas RPM/TPM/RPD project Gemini tercapai (0 kredit internal terpotong). Tunggu reset atau periksa Google AI Studio.
- **Menonaktifkan AI:** Ubah `AI_FEATURE_ENABLED=false` di `.env` atau matikan toggle di `/ai-usage/admin`. Modul SEO Checker dan GSC tetap berjalan normal.

---

## Pengaturan Scheduler

Laravel Scheduler hanya digunakan untuk men-dispatch job berkala (bukan menjalankan proses crawling/sync langsung di dalam scheduler).

- **Pengembangan lokal:**
  ```powershell
  php artisan schedule:work
  ```
- **Server produksi (cron setiap menit):**
  ```cron
  * * * * * cd /path/to/seo-tracker && php artisan schedule:run >> /dev/null 2>&1
  ```

---

## Instruksi Pengujian & Kualitas Kode

Test suite berjalan secara terisolasi menggunakan SQLite `:memory:` (dikonfigurasi di `phpunit.xml`) sehingga tidak pernah menyentuh database MySQL lokal.

```powershell
# Jalankan seluruh unit & feature tests
php artisan test

# Periksa standar gaya kode (Laravel Pint)
php vendor/bin/pint --test

# Verifikasi build aset Vite
npm run build
```

---

## Git Workflow

Repository ini menggunakan:
- Branch utama stabil: **`main`**
- Branch pengembangan: `feat/<modul>`, `fix/<isu>`, `docs/<topik>`
- Standar pesan commit: **Conventional Commits** (`type(scope): description`)

Baca panduan lengkap kontribusi, aturan commit, dan Pull Request pada [`CONTRIBUTING.md`](CONTRIBUTING.md).

---

## Catatan Keamanan

- **Jangan pernah** memasukkan `.env`, password, `GOOGLE_CLIENT_SECRET`, OAuth access/refresh token, private key, atau dump database ke dalam Git, log, maupun screenshot.
- Koneksi Google Search Console menggunakan OAuth 2.0 dengan scope minimum `webmasters.readonly`; aplikasi tidak pernah meminta password akun Google.
- Semua halaman internal dilindungi autentikasi session, verifikasi akun aktif, serta otorisasi role di server.
- Crawler HTTP dibatasi ketat pada domain allowlist, validasi DNS/IP (IPv4 & IPv6), validasi redirect per-hop, batas ukuran/timeout, serta menghormati `robots.txt`.
- Rincian threat model tersedia pada [`docs/12_SECURITY_AND_PRIVACY.md`](docs/12_SECURITY_AND_PRIVACY.md).
