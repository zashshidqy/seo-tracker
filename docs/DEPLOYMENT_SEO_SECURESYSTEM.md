# Deployment Guide — SEO TRACKER (`https://seo.securesystem.id`)

Dokumen ini merupakan panduan resmi persiapan, deployment, konfigurasi operasional, backup, dan rollback aplikasi **SEO TRACKER** pada subdomain produksi **`https://seo.securesystem.id`** tanpa mengganggu website utama **`securesystem.id`**.

> **Catatan Keamanan:** Dokumen ini **tidak** menyimpan password, `APP_KEY`, `GOOGLE_CLIENT_SECRET`, maupun token OAuth. Seluruh kredensial rahasia hanya boleh diisi langsung pada file `.env` server produksi.

---

## 1. Informasi Target & Persyaratan Server

| Komponen | Spesifikasi Wajib (Sesuai `composer.json` & Implementasi Aktual) |
|---|---|
| **Aplikasi** | SEO TRACKER (Laravel `^13.0`) |
| **Domain Utama (Jangan Diubah)** | `securesystem.id` |
| **Subdomain Target** | `https://seo.securesystem.id` |
| **Document Root Wajib** | `[PATH_PROYEK]/public` *(JANGAN arahkan ke root proyek Laravel)* |
| **PHP Minimum** | **PHP >= 8.3** (contoh teruji: PHP `8.3.16`) |
| **PHP Extensions Wajib** | `pdo`, `pdo_mysql`, `mbstring`, `openssl`, `xml`, `dom`, `curl`, `zip`, `fileinfo`, `tokenizer`, `ctype`, `json`, `gd` (untuk DomPDF/PhpSpreadsheet) |
| **Basis Data** | MySQL 8.0+ / MariaDB 10.6+ (terpisah dari database development) |
| **Dependensi Produksi** | `laravel/framework`, `barryvdh/laravel-dompdf`, `phpoffice/phpspreadsheet`, `laravel/tinker` |
| **Build Frontend** | Node.js 20+ / Vite 7 (menghasilkan `public/build/manifest.json` + bundle CSS/JS) |
| **Queue & Scheduler** | `QUEUE_CONNECTION=database` (`RunSeoAuditJob`, `SyncGscPerformanceJob`) + Cron `schedule:run` tiap menit |

---

## 2. Status Audit DNS & Konfigurasi Subdomain

### Temuan Audit DNS Aktual (18 Desember 2026)
Pemeriksaan DNS publik terhadap `1.1.1.1` (Cloudflare) dan `8.8.8.8` (Google) menunjukkan:
- `securesystem.id` → **`SERVFAIL`** (nameserver otoritatif belum merespons / delegasi NS atau DNSSEC pada registrar perlu diperiksa terlebih dahulu).
- `seo.securesystem.id` → **`SERVFAIL`** (record subdomain belum aktif).

### Aturan Penambahan DNS Subdomain `seo`
1. **Jangan mengubah** A record domain utama (`@`), `www`, MX record, TXT/SPF/DKIM, maupun nameserver yang dipakai website utama.
2. Setelah DNS utama `securesystem.id` dipastikan sehat di panel DNS/registrar (atau Cloudflare), tambahkan **hanya satu record** untuk subdomain `seo` sesuai instruksi resmi provider hosting Anda:

| Tipe | Host / Name | Target / Value | TTL | Catatan |
|---|---|---|---|---|
| `A` *(opsi VPS / cPanel IP)* | `seo` | `[IP_PUBLIC_SERVER_DARI_HOSTING]` | Auto / 300 | Gunakan IP resmi dari panel hosting, jangan menebak |
| *atau* `CNAME` *(opsi PaaS / hostname provider)* | `seo` | `[TARGET_HOSTNAME_DARI_HOSTING]` | Auto / 300 | Gunakan hanya jika diinstruksikan provider |

- **Jika memakai Cloudflare:** Mulai dengan **DNS Only (awan abu-abu)** sampai sertifikat SSL pada server asal aktif, lalu baru aktifkan **Proxied** dengan mode **Full (Strict)** dan isi `TRUSTED_PROXIES=*` pada `.env`.

---

## 3. Struktur Direktori & Document Root yang Aman

### Opsi A — VPS (Nginx + PHP-FPM 8.3 — Direkomendasikan dengan Release Directory)

Struktur direktori aman (mendukung rollback cepat):
```text
/var/www/seo-tracker/
├── releases/
│   ├── 20261218_1486ffc/     # Source code release saat ini
│   └── ...                   # Release sebelumnya untuk rollback
├── shared/
│   ├── .env                  # Environment produksi privat (chmod 600)
│   └── storage/              # Data upload, log, framework cache/views/sessions
└── current -> releases/20261218_1486ffc
```

Contoh **Nginx Server Block** (`/etc/nginx/sites-available/seo.securesystem.id`) — **hanya** melayani subdomain `seo.securesystem.id` tanpa menyentuh konfigurasi `securesystem.id`:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name seo.securesystem.id;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name seo.securesystem.id;

    root /var/www/seo-tracker/current/public;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/seo.securesystem.id/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/seo.securesystem.id/privkey.pem;

    add_header X-Frame-Options "DENY" always;
    add_header X-Content-Type-Options "nosniff" always;

    charset utf-8;
    client_max_body_size 10M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    # Blokir file tersembunyi (.env, .git, dll.) kecuali .well-known untuk ACME SSL
    location ~ /\.(?!well-known).* {
        deny all;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }
}
```

### Opsi B — cPanel / Shared Hosting (Apache / LiteSpeed)
1. Letakkan source code Laravel **di luar `public_html`**, misalnya di `/home/[CPANEL_USER]/apps/seo-tracker/`.
2. Pada menu **Domains / Subdomains**, buat subdomain `seo.securesystem.id` dan arahkan **Document Root** langsung ke:
   `/home/[CPANEL_USER]/apps/seo-tracker/public`
3. **Dilarang keras** memindahkan `public/index.php` ke root proyek atau menempatkan `.env`, `vendor/`, atau `storage/` di dalam folder yang dapat diakses browser.
4. File `public/.htaccess` bawaan proyek sudah menonaktifkan *directory listing* (`Options -MultiViews -Indexes`), memblokir *dotfiles* (kecuali `.well-known/`), dan mengarahkan routing ke `index.php`.
5. Pastikan versi PHP pada **MultiPHP Manager** untuk subdomain `seo.securesystem.id` diatur ke **PHP 8.3** (atau lebih baru).

---

## 4. Template Environment Produksi (`.env`)

Buat file `.env` baru secara khusus di server produksi (jangan menyalin `.env` lokal mentah). Isi nilai rahasia hanya di server:

```env
APP_NAME="SEO TRACKER"
APP_ENV=production
APP_KEY=base64:ISI_DARI_PHP_ARTISAN_KEY_GENERATE_ATAU_KEY_LAMA_JIKA_MIGRASI_DB
APP_DEBUG=false
APP_URL=https://seo.securesystem.id
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id
APP_FALLBACK_LOCALE=en

LOG_CHANNEL=daily
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ISI_NAMA_DB_PRODUCTION
DB_USERNAME=ISI_USER_DB_PRODUCTION
DB_PASSWORD=ISI_PASSWORD_DB_PRODUCTION

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

# Reverse Proxy & HTTPS Transport Security
# Isi "*" jika memakai Cloudflare/reverse proxy; kosongkan jika langsung terhubung ke klien
TRUSTED_PROXIES=
# Biarkan false saat pengujian SSL awal; ubah ke true setelah HTTPS stabil terverifikasi
SECURITY_HSTS_ENABLED=false
SECURITY_HSTS_MAX_AGE=31536000
SECURITY_HSTS_INCLUDE_SUBDOMAINS=false

FILESYSTEM_DISK=local
QUEUE_CONNECTION=database
CACHE_STORE=database

# Google Search Console OAuth 2.0 (Read-Only)
GOOGLE_CLIENT_ID=ISI_CLIENT_ID_GOOGLE
GOOGLE_CLIENT_SECRET=ISI_CLIENT_SECRET_GOOGLE
GOOGLE_REDIRECT_URI="https://seo.securesystem.id/google/callback"

# Konfigurasi Website Target Perusahaan
SEO_COMPANY_NAME="PT Asa Teknologi Informasi Indonesia"
SEO_DEMO_MODE=false
SEO_LOCAL_DEMO_PASSWORD=
SEO_ALLOWED_HOSTS=asatechid.com
SEO_SITEMAP_URL=https://asatechid.com/sitemap_index.xml
SEO_CRAWL_TIMEOUT=15
SEO_CRAWL_CONNECT_TIMEOUT=5
SEO_CRAWL_MAX_BYTES=5242880
SEO_CRAWL_MAX_REDIRECTS=5
SEO_CRAWL_CONCURRENCY=1
SEO_CRAWL_DELAY_MS=1000
SEO_CRAWLER_USER_AGENT="SEOTrackerBot/1.0"

# WordPress REST API (opsional; kosongkan jika endpoint Yoast publik read-only)
WP_REST_USERNAME=
WP_REST_APP_PASSWORD=
WP_YOAST_FOCUS_FIELD=yoast_focuskw

# Feature Flags (Ruang Lingkup Inti Aktif)
SEO_FEATURE_KEYWORD_MONITOR=false
SEO_FEATURE_ARTICLE_PERFORMANCE=false
SEO_FEATURE_AI_ASSISTANT=false
AI_FEATURE_ENABLED=false
AI_DATA_SHARING_APPROVED=false
```

> **Penting:**
> - **Jangan pernah mengganti `APP_KEY`** apabila database produksi sudah menyimpan koneksi Google OAuth (`gsc_connections.encrypted_token`). Mengganti `APP_KEY` membuat token terenkripsi tidak dapat dibaca.
> - Biarkan `SESSION_DOMAIN=null` agar cookie sesi hanya terikat pada host `seo.securesystem.id` dan tidak bocor ke `securesystem.id`.

---

## 5. Google Cloud Console OAuth & Integrasi WordPress

### Google Search Console OAuth 2.0
Route callback aktual aplikasi (`routes/web.php` baris 149): **`/google/callback`**.

1. Buka **Google Cloud Console → APIs & Services → Credentials → OAuth 2.0 Client ID**.
2. Pada bagian **Authorized redirect URIs**, **tambahkan** URI produksi berikut (tanpa menghapus URI lokal `http://127.0.0.1:8000/google/callback`):
   ```text
   https://seo.securesystem.id/google/callback
   ```
3. Pastikan **Authorized JavaScript origins** (jika digunakan) mencantumkan `https://seo.securesystem.id`.
4. Pastikan scope tetap read-only: `https://www.googleapis.com/auth/webmasters.readonly`.
5. Setelah login sebagai Admin di `https://seo.securesystem.id/google/connection`, klik **Hubungkan Google**, pilih properti `https://asatechid.com/`, lalu jalankan **Test Connection**.

### Integrasi WordPress (`asatechid.com`)
- Aplikasi hanya melakukan request **baca saja (`GET`)** ke XML Sitemap, halaman HTML artikel, dan WordPress REST API (`yoast_focuskw`).
- Pastikan server hosting produksi diizinkan melakukan outbound HTTPS (port `443`) ke `asatechid.com` dan tidak terblokir oleh firewall/WAF WordPress (jika WordPress menggunakan Cloudflare WAF / ModSecurity, izinkan User-Agent `SEOTrackerBot/1.0` atau IP keluar server hosting).

---

## 6. Langkah Instalasi, Build & Optimasi Produksi

### 1. Ambil Kode & Install Dependensi Produksi
```bash
git clone --branch refactor/internship-report-scope https://github.com/zashshidqy/seo-tracker.git .
composer install --no-dev --prefer-dist --optimize-autoloader
```

### 2. Build Asset Frontend
- Jika Node.js 20+ tersedia di server:
  ```bash
  npm ci
  npm run build
  ```
- Jika shared hosting tidak memiliki Node.js: jalankan `npm ci && npm run build` di PC lokal/CI, lalu unggah seluruh folder `public/build/` (termasuk `public/build/manifest.json`) ke server.

### 3. Izin Direktori & Storage Link
```bash
chown -R www-data:www-data storage bootstrap/cache
chmod -R 775 storage bootstrap/cache
php artisan storage:link
```
*(Sesuaikan user web server, mis. `www-data`, `nginx`, atau user cPanel. Jangan pernah memakai `chmod 777`.)*

### 4. Migrasi Database & Pembuatan Akun Admin Produksi
```bash
# Backup terlebih dahulu jika database sudah berisi data!
php artisan migrate --force
php artisan db:seed --class=ApplicationSettingSeeder --force
php artisan app:create-user
```
> **Dilarang menjalankan** `migrate:fresh`, `db:wipe`, atau `db:reset` di produksi.

### 5. Optimasi & Pemeriksaan Kesiapan
```bash
php artisan app:readiness-check --strict
php artisan optimize
php artisan queue:restart
```

---

## 7. Queue Worker & Laravel Scheduler

### Queue Worker (`QUEUE_CONNECTION=database`)
Job produksi aplikasi:
- `RunSeoAuditJob` (`timeout = 90s`, `tries = 3`, backoff `10, 30, 60s`)
- `SyncGscPerformanceJob` (`timeout = 180s`, `tries = 3`, backoff `15, 45, 90s`)

**Pada VPS (Supervisor — `/etc/supervisor/conf.d/seo-tracker-worker.conf`):**
```ini
[program:seo-tracker-worker]
process_name=%(program_name)s_%(process_num)02d
command=/usr/bin/php8.3 /var/www/seo-tracker/current/artisan queue:work database --queue=default --sleep=3 --tries=3 --max-time=3600 --timeout=200
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/var/www/seo-tracker/shared/storage/logs/worker.log
stopwaitsecs=210
```
Aktifkan:
```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start seo-tracker-worker:*
```

**Pada Shared Hosting tanpa Supervisor (Cron berbasis `--stop-when-empty`):**
```cron
* * * * * /usr/local/bin/ea-php83 /home/[USER]/apps/seo-tracker/artisan queue:work database --queue=default --stop-when-empty --tries=3 --timeout=180 >> /dev/null 2>&1
```
*(Pastikan path binary PHP 8.3 diverifikasi dengan `which php` atau dokumentasi cPanel provider, serta hindari eksekusi tumpang tindih dengan `flock` jika tersedia.)*

### Scheduler (`routes/console.php`)
Jadwal aktif aplikasi saat ini:
- `app:dispatch-gsc-sync` → setiap hari pukul **02:30 Asia/Jakarta** (`withoutOverlapping()`).

Tambahkan **satu** cron job untuk scheduler:
```cron
* * * * * cd /var/www/seo-tracker/current && /usr/bin/php8.3 artisan schedule:run >> /dev/null 2>&1
```
Uji jadwal secara aman:
```bash
php artisan schedule:list
```

---

## 8. Backup, Rollback & Prosedur Update

### Backup Rutin (Sebelum Setiap Update)
```bash
mkdir -p /var/backups/seo-tracker
mysqldump --single-transaction -u [DB_USER] -p [DB_DATABASE] | gzip > /var/backups/seo-tracker/db_$(date +%Y%m%d_%H%M%S).sql.gz
```
Simpan backup di luar document root publik dan uji pemulihan (*restore test*) secara berkala pada database staging.

### Prosedur Update Berikutnya
1. Backup database produksi & catat commit aktif (`git rev-parse HEAD`).
2. Tarik release baru ke folder release terpisah (atau `git pull` teruji), jalankan `composer install --no-dev --optimize-autoloader` dan `npm ci && npm run build`.
3. Jalankan `php artisan migrate --force` (hanya migrasi aman).
4. Arahkan symlink `current` ke release baru (jika memakai struktur release).
5. Jalankan `php artisan optimize`, `php artisan queue:restart`, dan `php artisan app:readiness-check --strict`.
6. Verifikasi `https://seo.securesystem.id/up` (HTTP 200) dan seluruh menu inti.

### Prosedur Rollback Cepat
1. Arahkan kembali symlink `current` ke folder release sebelumnya (atau `git checkout [COMMIT_SEBELUMNYA]`).
2. Jika migrasi terbaru menyebabkan masalah, pulihkan backup SQL sebelum update ke database tujuan yang terverifikasi (jangan pernah menjalankan `db:wipe` tanpa backup valid).
3. Jalankan `php artisan optimize:clear && php artisan optimize && php artisan queue:restart`.

---

## 9. Daftar Validasi Pasca-Deployment (Go-Live)

- [ ] `https://securesystem.id` tetap berjalan normal tanpa gangguan.
- [ ] `https://seo.securesystem.id` merespons HTTPS valid tanpa peringatan sertifikat dan redirect otomatis dari `http://`.
- [ ] `https://seo.securesystem.id/.env` dan `/.git/config` merespons **HTTP 403 / 404** (tidak terekspos).
- [ ] `php artisan app:readiness-check --strict` seluruhnya **PASS** (0 FAIL).
- [ ] Login, Logout, Dashboard, Article Management, SEO Checker, Audit History, SEO Issues, GSC Performance, Reports (PDF/Excel), Google Connection, Settings, User Management, dan Operations berjalan normal.
- [ ] OAuth `https://seo.securesystem.id/google/callback` berhasil menghubungkan properti `https://asatechid.com/` (*read-only*).
- [ ] WordPress Sitemap & Yoast *Focus Keyphrase* dapat dibaca dari server produksi.
- [ ] Queue worker memproses `RunSeoAuditJob` dan `SyncGscPerformanceJob` hingga status `completed`.
- [ ] Setelah HTTPS stabil 100%, ubah `SECURITY_HSTS_ENABLED=true` pada `.env` dan jalankan `php artisan config:cache`.
