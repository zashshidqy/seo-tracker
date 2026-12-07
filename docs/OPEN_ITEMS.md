# Open Items — SEO TRACKER

Dokumen ini mencatat informasi perusahaan, konfigurasi eksternal, dan keputusan bisnis yang belum tersedia dan **tidak boleh direkayasa**. Sistem dibangun dengan placeholder konfigurasi agar nilai-nilai ini dapat dimasukkan melalui `.env` atau halaman Settings setelah tersedia.

Terakhir diperbarui: 7 Desember 2026 (PHASE 1)

---

## 1. Informasi Perusahaan & Website WordPress

| Item | Placeholder | Status | Keterangan |
|---|---|---|---|
| Nama perusahaan | `[COMPANY_NAME]` | Pending | Digunakan pada branding laporan PDF/Excel dan User-Agent crawler |
| Domain WordPress resmi | `[WEBSITE_DOMAIN]` | Pending | Termasuk variasi `www` / non-`www` dan subdomain yang disetujui untuk allowlist (`SEO_ALLOWED_HOSTS`) |
| URL sitemap aktual | `[SITEMAP_URL]` | Pending | Contoh `/wp-sitemap.xml` atau `/sitemap_index.xml` (diverifikasi dari situs / `robots.txt`) |
| Kebijakan URL artikel | — | Pending | Pola URL yang dianggap artikel vs yang dikecualikan (tag, kategori, author, pagination, attachment) |
| Estimasi jumlah artikel & frekuensi audit | — | Pending | Menentukan batas batch, crawl delay, dan kapasitas queue worker |

## 2. Integrasi Google Search Console (GSC)

| Item | Placeholder | Status | Keterangan |
|---|---|---|---|
| Properti GSC aktif | `[GSC_PROPERTY]` | Pending | Nilai exact dari API (`https://.../` atau `sc-domain:...`) |
| Akun Google berizin | — | Pending | Akun perusahaan atau individu dengan akses ke properti GSC |
| Google OAuth Client ID & Secret | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | Pending | Dikelola privat di `.env` / secret manager; **jangan pernah dimasukkan ke Git, dokumentasi, atau chat** |
| Redirect URI staging/production | `GOOGLE_REDIRECT_URI` | Pending | Harus didaftarkan exact di Google Cloud Console |
| Jadwal sinkronisasi GSC | — | Pending | Waktu & rentang hari sinkronisasi berkala yang disetujui perusahaan |

## 3. Lingkungan, Keamanan, & Kebijakan Operasional

| Item | Status | Keterangan |
|---|---|---|
| Target server staging & production | Pending | OS, web server, versi PHP, MySQL, HTTPS, supervisor queue, cron scheduler |
| Kebijakan retensi data | Pending | Lama penyimpanan snapshot `audits`, `gsc_performance_rows`, dan `activity_logs` |
| Daftar akun pengguna produksi | Pending | Email & role (`admin`, `seo_staff`, `management`) untuk lingkungan produksi |
| Izin tampilan data laporan magang | Pending | Persetujuan perusahaan untuk menampilkan nama/domain/screenshot (atau perlu disamarkan) |

## 4. Lingkungan Lokal (Catatan Developer)

- **PATH Windows:** `php` (Laragon `php-8.3.16`) dan `mysql` (`mysql-8.4.3`) belum berada di PATH default Windows; disarankan menambahkannya ke Environment Variables Windows (atau menjalankan via Laragon Terminal) dan menghapus entry PATH lama yang tidak valid (`C:\php-8.4.13-Win32-vs17-x64`).
- **MySQL Service:** Pastikan service MySQL pada Laragon dalam keadaan berjalan (*Start MySQL*) sebelum menjalankan migrasi ke MySQL lokal (`seo_tracker`).
