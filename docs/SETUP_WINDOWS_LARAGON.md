# Panduan Setup & Operasional SEO TRACKER di Windows (Laragon)

Panduan ini disusun untuk menjalankan, memelihara, dan memverifikasi **SEO TRACKER** (Laravel 13) pada PC Windows menggunakan **Laragon**, agar tetap konsisten dengan pengembangan lintas OS (Fedora Linux ↔ Windows) tanpa merusak data lokal.

> **Aturan Keamanan Penting:**
> - **Jangan pernah** membagikan, mencetak ke dokumentasi, atau melakukan `git commit` terhadap file `.env`, `APP_KEY`, password database, `GOOGLE_CLIENT_SECRET`, `GEMINI_API_KEY`, `WP_REST_APP_PASSWORD`, maupun file dump `.sql`.
> - **Jangan pernah** menjalankan `php artisan key:generate` pada instalasi yang sudah memiliki data terenkripsi (`gsc_connections`), karena token OAuth yang tersimpan tidak akan bisa didekripsi lagi.
> - **Jangan pernah** menjalankan `php artisan migrate:fresh`, `php artisan db:wipe`, atau `php artisan db:reset` pada database lokal yang sudah berisi data operasional.

---

## 1. Persyaratan Environment (Windows + Laragon)

| Komponen | Kebutuhan Minimal | Terverifikasi di PC Windows Ini |
|---|---|---|
| OS | Windows 10 / 11 (64-bit) | Windows (PowerShell 5.1 / Laragon Terminal) |
| Local Stack | Laragon Full | Laragon (`C:\laragon`) |
| PHP | `>= 8.3` (`64-bit`) | PHP `8.3.16` (`C:\laragon\bin\php\php-8.3.16-Win32-vs16-x64`) |
| Ekstensi PHP | `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `gd`, `hash`, `iconv`, `intl`, `json`, `libxml`, `mbstring`, `openssl`, `pcre`, `PDO`, `pdo_mysql`, `pdo_sqlite`, `session`, `SimpleXML`, `sodium`, `tokenizer`, `xml`, `xmlreader`, `xmlwriter`, `zip` | Semua aktif & lulus `composer check-platform-reqs` |
| Composer | `2.x` | Composer `2.8.4` (`C:\laragon\bin\composer`) |
| Node.js & npm | Node `20+`, npm `10+` | Node `v24.21.0`, npm `12.0.2` |
| Database | MySQL `8.0+` atau MariaDB `10.6+` (`utf8mb4_unicode_ci`) | MySQL `8.4.3` |
| Direktori Proyek | `C:\laragon\www\seo-monitoring` | `C:\laragon\www\seo-monitoring` |

---

## 2. Pemilihan Versi PHP & Penggunaan Terminal di Laragon

Jika Laragon memiliki beberapa versi PHP (misalnya PHP 5.4, 7.4, 8.3, dan 8.4), pastikan versi aktif yang dipakai oleh aplikasi dan CLI adalah **PHP 8.3.x**:

1. Buka **Laragon** → klik kanan jendela Laragon → **PHP** → **Version** → pilih **`php-8.3.16-Win32-vs16-x64`**.
2. Jalankan service **MySQL** (dan Apache/Nginx jika menggunakan virtual host) melalui tombol **Start All** di Laragon.
3. Disarankan menggunakan **Laragon Terminal** (`Menu → Terminal`) karena PATH PHP, Composer, dan MySQL otomatis aktif di sesi terminal tersebut.
4. Jika menggunakan **Windows PowerShell** biasa dan perintah `php` / `composer` belum dikenali di PATH global Windows, aktifkan sementara untuk sesi PowerShell saat ini tanpa mengubah PATH sistem secara permanen:

```powershell
$env:PATH = "C:\laragon\bin\php\php-8.3.16-Win32-vs16-x64;C:\laragon\bin\composer;" + $env:PATH
cd C:\laragon\www\seo-monitoring
```

Verifikasi versi dan ekstensi PHP:

```powershell
php -v
php -m
composer --version
composer check-platform-reqs
node -v
npm -v
```

---

## 3. Mengambil Update Terbaru dari GitHub dengan Aman

Sebelum menarik perubahan dari GitHub (misalnya setelah mengerjakan fitur di Fedora Linux), periksa kondisi repository terlebih dahulu:

```powershell
git status -sb
git branch --show-current
git fetch --all --prune
git log HEAD..origin/main --oneline
```

Jika working tree bersih dan Anda berada di branch `main`, tarik pembaruan menggunakan *fast-forward*:

```powershell
git pull --ff-only origin main
```

> Hindari `git reset --hard`, `git clean -fd`, atau `git checkout -- .` agar pekerjaan lokal tidak hilang.

---

## 4. Konfigurasi `.env` dan Perlindungan `APP_KEY`

1. Jika file `.env` **sudah ada**, **jangan menimpanya** dengan `.env.example` atau `.env` dari mesin lain. Bandingkan secara manual variabel baru dari `.env.example` bila ada fitur baru (misalnya `WP_REST_USERNAME`, `WP_REST_APP_PASSWORD`, `WP_YOAST_FOCUS_FIELD`, `AI_MAX_OUTPUT_TOKENS`, `AI_TIMEOUT_SECONDS`).
2. Jika instalasi baru dan `.env` belum ada:
   ```powershell
   Copy-Item .env.example .env
   php artisan key:generate
   ```
3. Pengaturan lokal standar di Windows + Laragon:

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=seo_tracker
DB_USERNAME=root
DB_PASSWORD=

QUEUE_CONNECTION=database
SESSION_DRIVER=database
CACHE_STORE=database

GOOGLE_REDIRECT_URI=http://127.0.0.1:8000/google/callback
WP_YOAST_FOCUS_FIELD=yoast_focuskw
```

> **Catatan `APP_KEY`:** Jangan jalankan `php artisan key:generate` jika database `seo_tracker` sudah memiliki baris aktif pada `gsc_connections`, karena `encrypted_token` dienkripsi menggunakan `APP_KEY` tersebut.

---

## 5. Sinkronisasi Database & Migrasi

Database lokal Windows dan database Fedora **tidak sinkron otomatis melalui Git**.

1. Pastikan MySQL Laragon berjalan dan database `seo_tracker` tersedia.
2. Sebelum menjalankan migrasi baru pada database yang sudah berisi data penting, buat backup lokal terlebih dahulu (di luar folder repo atau ke folder terabaikan):
   ```powershell
   mysqldump --single-transaction --routines --triggers --default-character-set=utf8mb4 -u root seo_tracker > "$env:USERPROFILE\Desktop\seo_tracker_backup_$(Get-Date -Format yyyyMMdd_HHmm).sql"
   ```
3. Periksa status migrasi lalu jalankan migrasi baru yang aman:
   ```powershell
   php artisan migrate:status
   php artisan migrate
   ```
4. Jika ingin memindahkan data dari Fedora ke Windows, ekspor dump SQL dari Fedora terlebih dahulu lalu impor secara terarah ke database `seo_tracker` (pastikan `APP_KEY` sama bila ingin mempertahankan token OAuth terenkripsi dari dump tersebut).

---

## 6. Instalasi Dependency, Storage Link & Build Frontend

Setiap kali menarik update baru dari GitHub:

```powershell
# 1. Dependency PHP (sesuai composer.lock)
composer install --no-interaction

# 2. Dependency frontend (gunakan npm ci bila package-lock.json berubah)
npm ci
npm run build

# 3. Pastikan symlink public/storage tersedia (hanya jika belum terhubung)
php artisan storage:link

# 4. Bersihkan cache bootstrap Laravel
php artisan optimize:clear
```

---

## 7. Integrasi Google Search Console (OAuth 2.0)

- Ruang lingkup (*scope*) yang digunakan adalah **`https://www.googleapis.com/auth/webmasters.readonly`** (*read-only*).
- Pastikan **host dan port** saat membuka aplikasi di browser **sama persis** dengan `APP_URL` dan `GOOGLE_REDIRECT_URI` (gunakan `http://127.0.0.1:8000`, jangan mencampur dengan `http://localhost:8000` agar cookie sesi `state` OAuth tidak hilang saat callback).
- Pastikan URI `http://127.0.0.1:8000/google/callback` sudah terdaftar pada *Authorized redirect URIs* di Google Cloud Console.
- Buka halaman `/google/connection` untuk memeriksa status koneksi aktif, daftar properti GSC, atau melakukan pengujian koneksi tanpa menghapus koneksi yang sudah ada.
- Modul **Keyword Monitor** (`/keywords`) dan **Article Performance** (`/article-performance`) berjalan berbasis data **GSC-only** (`clicks`, `impressions`, `ctr`, serta label *Average Position* yang tepat — tidak ada SERP API berbayar atau scraping Google).

---

## 8. Integrasi WordPress & Yoast Focus Keyphrase

- Daftar domain target yang diizinkan dan URL sitemap dikonfigurasi melalui menu **Settings** (`/settings`, tabel `application_settings`).
- Pengambilan judul artikel menggunakan prioritas: WordPress REST API (`title.rendered`) → HTML `<title>` → `og:title` → `<h1>`.
- Sinkronisasi **Yoast Focus Keyphrase** menggunakan `WP_YOAST_FOCUS_FIELD` (default `yoast_focuskw`) melalui WordPress REST API secara *read-only*. Jika field Yoast di WordPress dilindungi autentikasi, isi `WP_REST_USERNAME` dan `WP_REST_APP_PASSWORD` di `.env` (menggunakan WordPress Application Password, bukan password admin utama).
- Perintah CLI opsional untuk sinkronisasi manual:
  ```powershell
  php artisan app:backfill-article-titles
  php artisan app:sync-yoast-focus-keywords
  ```

---

## 9. Menjalankan Server, Queue Worker & Scheduler di Windows

Karena aplikasi menggunakan `QUEUE_CONNECTION=database`, jalankan **3 jendela terminal terpisah** (Laragon Terminal atau PowerShell dengan PATH PHP 8.3 aktif) agar seluruh fitur asinkron dan sinkronisasi otomatis benar-benar berjalan di lokal:

### Terminal 1 — Laravel Development Server
```powershell
php artisan serve --host=127.0.0.1 --port=8000
```
Akses aplikasi melalui browser pada: `http://127.0.0.1:8000`

### Terminal 2 — Queue Worker (Wajib untuk Audit SEO, Import Sitemap, GSC & Keyword Sync)
```powershell
php artisan queue:work --tries=3
```

### Terminal 3 — Laravel Scheduler (Opsional di lokal jika ingin menjalankan jadwal otomatis)
```powershell
php artisan schedule:work
```
Jadwal yang terdaftar dapat diverifikasi dengan `php artisan schedule:list`:
- `app:dispatch-gsc-sync` — Harian pukul `02:30` (`Asia/Jakarta`)
- `app:dispatch-keyword-monitor-sync` — Mingguan setiap Senin pukul `03:00` (`Asia/Jakarta`)

---

## 10. Verifikasi & Pengujian Rutin

Jalankan serangkaian pemeriksaan berikut untuk memvalidasi kesehatan aplikasi di Windows (seluruh *automated test* menggunakan konfigurasi terisolasi di `phpunit.xml` sehingga **tidak menghapus atau mereset database lokal `seo_tracker`**):

```powershell
php artisan about
php artisan app:readiness-check
php artisan migrate:status
php artisan test
php vendor/bin/pint --test
npm run build
```

---

## 11. Troubleshooting Umum di Windows + Laragon

| Gejala | Penyebab Umum | Solusi |
|---|---|---|
| `php is not recognized` di PowerShell | Binary PHP Laragon belum ada di PATH global Windows | Gunakan Laragon Terminal atau prepend PATH PHP 8.3 di sesi PowerShell (`$env:PATH = "C:\laragon\bin\php\php-8.3.16-Win32-vs16-x64;C:\laragon\bin\composer;" + $env:PATH`). |
| Error `Validasi OAuth state gagal atau sesi kadaluarsa` | Akses browser memakai `localhost:8000` sedangkan `GOOGLE_REDIRECT_URI` memakai `127.0.0.1:8000` | Selalu buka aplikasi pada origin yang identik dengan `GOOGLE_REDIRECT_URI` (`http://127.0.0.1:8000`). |
| Job audit/sync tertahan di status `queued` | Proses `queue:work` belum dijalankan | Buka terminal terpisah dan jalankan `php artisan queue:work --tries=3`, lalu pantau di `/operations`. |
| Error dekripsi token OAuth (`The payload is invalid`) | `APP_KEY` di `.env` berubah atau berbeda dengan key saat token dienkripsi | Kembalikan `APP_KEY` asli sebelum data dienkripsi; jika tidak tersedia, lakukan disconnect & reconnect Google OAuth di `/google/connection`. |
| Tampilan CSS/JS lama atau rusak setelah `git pull` | Aset Vite belum dibangun ulang | Jalankan `npm run build` dan `php artisan optimize:clear`, lalu hard-refresh browser (`Ctrl+Shift+R`). |
| Koneksi MySQL ditolak (`SQLSTATE[HY000] [2002]`) | Service MySQL Laragon belum menyala | Buka aplikasi Laragon dan klik **Start All** (pastikan MySQL aktif di port `3306`). |
| Perbedaan penulisan nama file lintas OS | Windows *case-insensitive*, sedangkan Fedora *case-sensitive* | Selalu samakan persis kapitalisasi nama class, namespace, dan view Blade agar tetap kompatibel saat kembali ke Fedora. |
