# Panduan Setup & Validasi SEO TRACKER di Linux Fedora

Panduan ini disusun agar instalasi lokal **SEO TRACKER** (Laravel 13) di Linux Fedora berjalan stabil dan memiliki perilaku yang konsisten dengan instalasi Windows (Laragon), tanpa perlu memahami administrasi Linux secara mendalam.

> **Aturan Keamanan Penting:**
> - Jangan pernah membagikan, menaruh di dokumentasi, atau melakukan `git commit` pada file `.env`, password database, `APP_KEY`, `GOOGLE_CLIENT_SECRET`, API key Gemini, maupun file dump `.sql`.
> - Jangan menjalankan `php artisan migrate:fresh` atau `php artisan db:wipe` jika database sudah berisi data penting.

---

## 1. Persyaratan Environment

Berdasarkan `composer.json`, `composer.lock`, `package.json`, dan `README.md`, lingkungan Fedora membutuhkan:

| Komponen | Kebutuhan Minimal | Terverifikasi di Fedora 43 |
|---|---|---|
| OS | Linux Fedora (x86_64 / arm64) | Fedora 43 (`x86_64`) |
| PHP | `>= 8.3` | PHP `8.4.27` |
| Ekstensi PHP | `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `gd`, `hash`, `intl`, `libxml`, `mbstring`, `openssl`, `pcntl`, `pcre`, `PDO`, `pdo_mysql`, `pdo_sqlite`, `posix`, `session`, `sodium`, `tokenizer`, `xml`, `zip` | Semua tersedia |
| Composer | `2.x` | Composer `2.11.1` |
| Node.js & npm | Node `20+`, npm `10+` | Node `v22.22.2`, npm `10.9.7` |
| Database | MySQL `8.0+` atau MariaDB `10.6+` (`utf8mb4_unicode_ci`) | MariaDB `10.11.18` |
| Git | `2.x` | Git `2.56.1` |

---

## 2. Instalasi Dependency di Fedora (DNF)

Jika laptop Fedora belum memiliki PHP, Composer, Node.js, MariaDB, atau Git, pasang melalui package manager resmi Fedora (`dnf`):

```bash
sudo dnf install -y \
  git \
  php php-cli php-common php-mbstring php-xml php-mysqlnd php-pdo \
  php-gd php-zip php-intl php-bcmath php-process php-sodium php-opcache php-sqlite3 \
  composer \
  nodejs npm \
  mariadb mariadb-server
```

Aktifkan dan jalankan service MariaDB agar otomatis menyala saat laptop dinyalakan:

```bash
sudo systemctl enable --now mariadb
sudo systemctl status mariadb --no-pager
```

Verifikasi seluruh versi dan ekstensi terpasang:

```bash
php -v
php -m
composer --version
node -v
npm -v
mariadb --version
```

---

## 3. Clone Repository dari GitHub

Karena repository bersifat **private**, siapkan autentikasi GitHub terlebih dahulu (disarankan menggunakan GitHub CLI `gh`):

```bash
sudo dnf install -y gh
gh auth login
```

Lalu clone repository ke folder kerja Anda:

```bash
git clone https://github.com/zashshidqy/seo-tracker.git seo-monitoring
cd seo-monitoring
```

Pastikan branch aktif adalah `main` dan working tree bersih:

```bash
git branch
git status
```

---

## 4. Setup Database (MariaDB di Fedora)

### A. Buat Database dan User Lokal

Berbeda dengan Laragon di Windows (yang mengizinkan `root` tanpa password lewat TCP `127.0.0.1`), MariaDB di Fedora menggunakan autentikasi `unix_socket` untuk `root`. Cara paling aman dan konsisten adalah membuat user lokal khusus untuk aplikasi:

```bash
sudo mariadb -e "
CREATE DATABASE IF NOT EXISTS seo_tracker CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'seo_tracker'@'127.0.0.1' IDENTIFIED BY 'GANTI_PASSWORD_LOKAL_ANDA';
CREATE USER IF NOT EXISTS 'seo_tracker'@'localhost' IDENTIFIED BY 'GANTI_PASSWORD_LOKAL_ANDA';
GRANT ALL PRIVILEGES ON seo_tracker.* TO 'seo_tracker'@'127.0.0.1';
GRANT ALL PRIVILEGES ON seo_tracker.* TO 'seo_tracker'@'localhost';
FLUSH PRIVILEGES;
"
```

Uji koneksi database (masukkan password yang baru Anda buat):

```bash
mariadb -h 127.0.0.1 -u seo_tracker -p -e "SELECT DATABASE(), VERSION();" seo_tracker
```

### B. Opsi 1 — Mulai dari Database Baru (Kosong)

Lanjutkan ke **Bagian 5 (Setup Laravel)** dan jalankan `php artisan migrate`.

### C. Opsi 2 — Migrasi / Impor Dump Database dari PC Windows (Laragon)

Jika Anda ingin memindahkan data dari PC Windows (akun pengguna, artikel, riwayat audit, data GSC, pengaturan aplikasi):

1. **Di PC Windows (Laragon Terminal)**, ekspor database secara aman:
   ```powershell
   mysqldump --single-transaction --routines --triggers --default-character-set=utf8mb4 -u root seo_tracker > seo_tracker_dump.sql
   ```
2. Salin file `seo_tracker_dump.sql` ke laptop Fedora (simpan **di luar folder repository** agar tidak ikut terlacak Git, misalnya di `~/Downloads/seo_tracker_dump.sql`).
3. **Di Fedora**, impor file dump sambil mengonversi collation MySQL 8 (`utf8mb4_0900_ai_ci`) ke `utf8mb4_unicode_ci` agar kompatibel penuh dengan MariaDB 10.11:
   ```bash
   sed 's/utf8mb4_0900_ai_ci/utf8mb4_unicode_ci/g; s/utf8mb4_0900_as_cs/utf8mb4_unicode_ci/g' \
     ~/Downloads/seo_tracker_dump.sql | mariadb -h 127.0.0.1 -u seo_tracker -p seo_tracker
   ```
4. **Sangat Penting terkait `APP_KEY`:** Jika dump mengandung data terenkripsi Laravel (seperti token Google Search Console di tabel `gsc_connections`), Anda **wajib menyalin nilai `APP_KEY` yang sama persis** dari file `.env` PC Windows ke `.env` Fedora (jangan menjalankan `php artisan key:generate`).
5. Setelah impor selesai, jalankan `php artisan migrate` untuk menerapkan migration baru (jika ada) tanpa menghapus data.

---

## 5. Setup Laravel

Jalankan perintah berikut dari root folder project:

```bash
# 1. Pasang dependency PHP sesuai composer.lock
composer install --no-interaction

# 2. Salin .env.example menjadi .env (hanya jika .env belum ada)
cp -n .env.example .env
```

Edit file `.env` dan sesuaikan konfigurasi lokal Anda:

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
DB_USERNAME=seo_tracker
DB_PASSWORD=GANTI_PASSWORD_LOKAL_ANDA

SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database
```

Selanjutnya:

```bash
# 3. Buat APP_KEY HANYA jika .env belum punya APP_KEY dan Anda TIDAK membawa data terenkripsi dari PC Windows
php artisan key:generate

# 4. Jalankan migration yang aman (tidak menghapus data)
php artisan migrate

# 5. Periksa status migration dan kesiapan aplikasi
php artisan migrate:status
php artisan app:readiness-check
```

### Permission Direktori

Pastikan direktori `storage/` dan `bootstrap/cache/` dapat ditulis oleh user Linux Anda:

```bash
chmod -R u+rwX storage bootstrap/cache
```

### Membuat Akun Pengguna Lokal (Jika Database Baru)

Aplikasi tidak menyediakan halaman registrasi publik. Buat akun admin awal lewat Artisan CLI:

```bash
php artisan app:create-user --name="Administrator" --email="admin@perusahaan.local" --role=admin
```

*(Anda akan diminta memasukkan password minimal 8 karakter secara interaktif.)*

---

## 6. Build Frontend (Vite)

Pasang dependency Node.js sesuai `package-lock.json` dan bangun aset produksi:

```bash
npm ci
npm run build
```

Pastikan hasil build muncul di `public/build/manifest.json` dan `public/build/assets/` tanpa error.

Jika sedang mengubah file CSS/JS dan butuh auto-reload, gunakan:

```bash
npm run dev
```

---

## 7. Setup Google Search Console OAuth

SEO TRACKER menggunakan Google OAuth 2.0 dengan scope minimum **read-only** (`https://www.googleapis.com/auth/webmasters.readonly`), validasi `state` berbasis database session, dan pemeriksaan kesesuaian origin host.

1. Buka [Google Cloud Console](https://console.cloud.google.com/) pada project OAuth yang sama dengan PC Windows.
2. Pastikan **Google Search Console API** aktif.
3. Masuk ke **APIs & Services → Credentials → OAuth 2.0 Client IDs**.
4. Pada bagian **Authorized redirect URIs**, pastikan alamat lokal Fedora berikut terdaftar:
   ```text
   http://127.0.0.1:8000/google/callback
   ```
   *(Di PC Windows dengan Laragon, sebelumnya mungkin hanya terdaftar `http://seo-tracker.test/google/callback`. Anda boleh menyimpan keduanya sekaligus.)*
5. Isi variabel berikut di `.env` lokal Anda secara privat:
   ```dotenv
   APP_URL=http://127.0.0.1:8000
   GOOGLE_CLIENT_ID="isi-client-id-anda"
   GOOGLE_CLIENT_SECRET="isi-client-secret-anda"
   GOOGLE_REDIRECT_URI="${APP_URL}/google/callback"
   ```
6. **Penting:** Selalu buka aplikasi di browser menggunakan **`http://127.0.0.1:8000`** (jangan mencampur dengan `http://localhost:8000`), karena aplikasi sengaja memblokir *origin mismatch* agar cookie sesi OAuth `state` tetap terbawa saat callback dari Google.

---

## 8. Cara Menjalankan Aplikasi

Untuk menjalankan SEO TRACKER secara lengkap di Fedora, Anda membutuhkan **minimal 2 terminal** (Web Server + Queue Worker), dan **terminal ke-3** jika membutuhkan Scheduler lokal.

### Terminal 1 — Web Server Laravel

```bash
php artisan serve --host=127.0.0.1 --port=8000
```

Buka di browser: **http://127.0.0.1:8000**

### Terminal 2 — Queue Worker (Wajib untuk Audit SEO, Import Sitemap, & Sync GSC)

Aplikasi memakai `QUEUE_CONNECTION=database` (`retry_after = 240` detik, timeout job terbesar `180` detik). Jalankan worker dengan perintah:

```bash
php artisan queue:work database --queue=default --tries=3 --timeout=180 --sleep=3
```

Untuk memeriksa atau mengulang job yang gagal:

```bash
php artisan queue:failed
php artisan queue:retry all
```

### Terminal 3 — Laravel Scheduler (Opsional untuk Development)

Scheduler menjalankan command `app:dispatch-gsc-sync` setiap hari pukul `02:30` `Asia/Jakarta` (hanya men-dispatch job ke queue).

- **Mode development lokal:**
  ```bash
  php artisan schedule:work
  ```
- **Memeriksa daftar jadwal:**
  ```bash
  php artisan schedule:list
  ```
- **Mode server Linux (Cron tiap menit via `crontab -e`):**
  ```cron
  * * * * * cd /home/zhundy/ASATECH/Website/seo-monitoring && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
  ```

### Alternatif Satu Perintah (Development All-in-One)

Repository juga menyediakan script Composer untuk menjalankan web server, queue, log viewer (`pail`), dan Vite dev server bersamaan:

```bash
composer run dev
```

### Menghentikan & Menjalankan Ulang Service

- **Menghentikan server / queue / scheduler:** Tekan `Ctrl + C` pada masing-masing terminal.
- **Menjalankan ulang setelah mengubah `.env` atau kode PHP:**
  ```bash
  php artisan optimize:clear
  php artisan queue:restart
  ```
  Lalu jalankan ulang `php artisan serve` dan `php artisan queue:work ...`.
- **Restart MariaDB (jika dibutuhkan):**
  ```bash
  sudo systemctl restart mariadb
  ```

---

## 9. Verifikasi & Pengujian

Jalankan rangkaian pemeriksaan berikut untuk memastikan instalasi lokal sehat (test suite memakai SQLite `:memory:` sehingga tidak menyentuh MariaDB lokal):

```bash
php artisan about
php artisan migrate:status
php artisan app:readiness-check
php artisan test
php vendor/bin/pint --test
npm run build
```

---

## 10. Perbedaan Windows (Laragon) vs Linux Fedora

| Aspek | Windows (Laragon) | Linux Fedora |
|---|---|---|
| Database Server | MySQL 8.4 (`root` tanpa password via `127.0.0.1`) | MariaDB 10.11 (`root` via `unix_socket`, disarankan user khusus `seo_tracker` dengan password) |
| Collation Dump SQL | MySQL 8 sering memakai `utf8mb4_0900_ai_ci` | MariaDB 10.11 memakai `utf8mb4_unicode_ci` (konversi dengan `sed` saat impor) |
| Local URL | Sering menggunakan virtual host `http://seo-tracker.test` | `php artisan serve` menggunakan `http://127.0.0.1:8000` (tambahkan ke Google OAuth Redirect URI) |
| Case-Sensitivity Filesystem | NTFS tidak case-sensitive | Btrfs / ext4 **case-sensitive** (nama file class & Blade harus persis) |
| Manajemen Service | GUI Laragon (Start/Stop All) | `systemctl` untuk MariaDB & terminal untuk `artisan serve` / `queue:work` / `schedule:work` |
| Ekstensi PHP `pcntl`/`posix` | Tidak tersedia di Windows | Tersedia native di Fedora (mendukung signal handling queue worker & `laravel/pail`) |

---

## 11. Troubleshooting Umum di Fedora

1. **`ERROR 1698 (28000): Access denied for user 'root'@'localhost'`**
   - Penyebab: `.env` masih memakai `DB_USERNAME=root`, sedangkan MariaDB Fedora memakai `unix_socket` untuk `root`.
   - Solusi: Buat user `seo_tracker` sesuai Bagian 4A dan set `DB_USERNAME=seo_tracker` + `DB_PASSWORD` di `.env`.

2. **`ERROR 1273 (HY000): Unknown collation: 'utf8mb4_0900_ai_ci'`**
   - Penyebab: File dump berasal dari MySQL 8.x di Windows.
   - Solusi: Jalankan perintah impor dengan `sed` pada Bagian 4C langkah 3.

3. **Error OAuth: *Host aplikasi tidak sama dengan origin `GOOGLE_REDIRECT_URI`***
   - Penyebab: Membuka aplikasi lewat `http://localhost:8000` padahal `GOOGLE_REDIRECT_URI` memakai `http://127.0.0.1:8000/google/callback`.
   - Solusi: Buka selalu lewat `http://127.0.0.1:8000`, dan pastikan `http://127.0.0.1:8000/google/callback` terdaftar di Google Cloud Console.

4. **Error Dekripsi Token GSC (`The MAC is invalid`) setelah Impor Dump**
   - Penyebab: `APP_KEY` di `.env` Fedora berbeda dari `APP_KEY` PC Windows tempat token dienkripsi.
   - Solusi: Salin nilai `APP_KEY` yang sama persis dari PC Windows ke `.env` Fedora, lalu jalankan `php artisan config:clear`.

5. **Audit SEO atau Sync GSC Terus Berstatus `Queued`**
   - Penyebab: Queue worker belum dijalankan.
   - Solusi: Jalankan `php artisan queue:work database --queue=default --tries=3 --timeout=180 --sleep=3` di terminal terpisah.

6. **Port `8000` Sudah Dipakai (`Address already in use`)**
   - Solusi: Hentikan proses `php artisan serve` lama (`pkill -f "artisan serve"`) atau gunakan port lain (`--port=8001`, dan sesuaikan `APP_URL` serta `GOOGLE_REDIRECT_URI` jika diperlukan).

7. **Permission Denied pada `storage/logs/laravel.log`**
   - Solusi: Jalankan `chmod -R u+rwX storage bootstrap/cache`. Jika nanti memakai Nginx/Apache di Fedora dengan SELinux aktif, berikan konteks SELinux `httpd_sys_rw_content_t` pada `storage/` dan `bootstrap/cache/`.

8. **Perubahan `.env` Tidak Terbaca di `php artisan serve` (Terbentur File `.env.local`)**
   - Penyebab: `php artisan serve` meneruskan variabel `APP_ENV=local` ke proses web server PHP. Jika file `.env.local` ada di root project, Laravel otomatis memuat `.env.local` dan **mengabaikan `.env`**.
   - Solusi: Jangan menyimpan file cadangan dengan nama `.env.local`; gunakan nama `.env.backup` (sudah diabaikan `.gitignore`), lalu restart `php artisan serve`.

---

## 12. Cara Memperbarui Kode dari GitHub

Setiap kali ada pembaruan baru di branch `main` (misalnya setelah bekerja di PC Windows):

```bash
# 1. Pastikan tidak ada perubahan lokal yang belum disimpan
git status

# 2. Tarik perubahan terbaru dari branch main
git pull origin main

# 3. Sinkronkan dependency jika composer.lock atau package-lock.json berubah
composer install --no-interaction
npm ci
npm run build

# 4. Terapkan migration baru secara aman (JANGAN pakai migrate:fresh)
php artisan migrate

# 5. Bersihkan cache dan restart queue worker agar memakai kode terbaru
php artisan optimize:clear
php artisan queue:restart
```
