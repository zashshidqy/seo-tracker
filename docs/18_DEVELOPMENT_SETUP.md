# 18 — Development Setup

## 1. Prasyarat

- PHP >= 8.3 dan ekstensi Laravel yang diperlukan.
- Composer.
- MySQL.
- Node.js + npm untuk Vite dan asset frontend.
- Git.
- Google Cloud OAuth credentials hanya ketika mulai mengerjakan GSC integration.

Laravel 13 memerlukan PHP 8.3 atau lebih baru. Periksa dokumentasi Laravel resmi untuk daftar ekstensi PHP yang sesuai dengan deployment target.

## 2. Membuat project

```bash
composer create-project laravel/laravel seo-tracker
cd seo-tracker
cp .env.example .env
php artisan key:generate
```

Konfigurasi database pada `.env`, kemudian:

```bash
php artisan migrate
npm install
npm run build
php artisan serve
```

## 3. Paket yang dipertimbangkan

Wajib/utama:
- `google/apiclient` — Google OAuth dan API (verifikasi versi PHP/Laravel kompatibel ketika install).
- Symfony DomCrawler + CssSelector atau Laravel HTTP client + DOMDocument — parsing HTML. Pilih satu pendekatan utama.
- Chart.js — grafik.

Opsional ketika modul siap:
- `maatwebsite/excel` — export/import Excel.
- `barryvdh/laravel-dompdf` — PDF.
- Package role/permission — hanya bila permission granular dibutuhkan; role sederhana dapat memakai policy/middleware Laravel.

Jangan install semua dependency di awal. Verifikasi versi package dengan PHP/Laravel 13 sebelum mengunci `composer.json`.

## 4. Environment variables

Contoh placeholder; jangan isi secret di file yang dikomit:

```dotenv
APP_NAME="SEO TRACKER"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
APP_TIMEZONE=Asia/Jakarta

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=seo_tracker
DB_USERNAME=your_local_user
DB_PASSWORD=your_local_password

QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database

GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI=http://127.0.0.1:8000/google/callback

SEO_ALLOWED_HOSTS=example.com,www.example.com
SEO_SITEMAP_URL=https://example.com/wp-sitemap.xml
SEO_CRAWL_TIMEOUT=15
SEO_CRAWL_MAX_BYTES=5242880
SEO_CRAWL_MAX_REDIRECTS=5
SEO_CRAWL_CONCURRENCY=1
SEO_CRAWL_DELAY_MS=1000
```

Nilai domain/sitemap di atas hanya contoh placeholder. Ganti berdasarkan izin dan konfigurasi nyata perusahaan. Variabel allowlist harus diproses sebagai konfigurasi tepercaya, bukan input pengguna bebas.

## 5. Queue dan scheduler lokal

Jalankan migration queue sesuai konfigurasi Laravel, kemudian:

```bash
php artisan queue:work --tries=3
```

Scheduler lokal dapat dijalankan melalui mekanisme yang sesuai OS; untuk development, `php artisan schedule:work` dapat digunakan jika tersedia pada versi Laravel.

## 6. Development workflow

```bash
php artisan test
./vendor/bin/pint
npm run build
```

Tambahkan PHPStan/Larastan atau static analysis lain setelah konfigurasi proyek stabil.

## 7. Data demo

Seeder hanya untuk data palsu yang jelas ditandai demo. Jangan menggunakan token, email, query, URL privat, atau data perusahaan produksi dalam seeder/repository.
