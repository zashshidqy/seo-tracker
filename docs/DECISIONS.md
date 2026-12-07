# Architectural & Specification Decisions — SEO TRACKER

Dokumen ini mencatat resolusi atas konflik atau celah spesifikasi yang teridentifikasi pada `PROJECT_DISCOVERY_REPORT.md` (PHASE 0) agar seluruh fase implementasi konsisten dan dapat diaudit.

Terakhir diperbarui: 7 Desember 2026 (PHASE 1)

---

## DEC-001 — PHP Runtime Lokal
- **Konteks:** Laragon menyediakan PHP 8.3.16 dan PHP 8.4.5. Dokumentasi mensyaratkan PHP `>= 8.3` untuk Laravel 13.
- **Keputusan:** Menggunakan **PHP 8.3.16** sebagai baseline pengembangan lokal (kompatibel penuh dengan PHP 8.4+).
- **Dampak:** Semua ekstensi yang dibutuhkan Laravel 13, MySQL, DOM/XML, GD, Zip, Intl, dan Sodium aktif.

## DEC-002 — Struktur Urutan Fase Implementasi
- **Konteks:** `15_IMPLEMENTATION_PLAN.md` menggunakan Sprint 0–11, sedangkan `docs/Prompt-Master.md` menggunakan PHASE 0–12 (memindahkan fondasi UI Neobrutalism lebih awal sebelum modul CRUD).
- **Keputusan:** Mengikuti urutan **PHASE 0–12** yang memetakan seluruh deliverables Sprint 0–11 secara terpadu.
- **Dampak:** Setiap modul sejak PHASE 2+ langsung memakai layout Neobrutalism, navigasi, dan state UI yang konsisten.

## DEC-003 — Batas Panjang Unique Index MySQL (`utf8mb4`)
- **Konteks:** `06_DATABASE_DICTIONARY.md` menetapkan `articles.normalized_url VARCHAR(2048) UNIQUE`. Pada MySQL InnoDB (`utf8mb4`), batas panjang key adalah 3072 byte (~768 karakter), sehingga unique index langsung pada `VARCHAR(2048)` akan gagal (`SQLSTATE 42000 / error 1071`).
- **Keputusan:** Pada PHASE 2, tabel `articles` akan menyertakan kolom `normalized_url_hash CHAR(64) UNIQUE` (SHA-256 dari `normalized_url`) sementara `normalized_url` tetap `VARCHAR(2048)`. Tabel `gsc_performance_rows` juga menyertakan kolom `property_hash CHAR(64)` dalam unique logical key sesuai catatan `06_DATABASE_DICTIONARY.md`.
- **Dampak:** Deduplikasi URL dan baris GSC 100% aman dari error panjang indeks MySQL.

## DEC-004 — Status Audit untuk Halaman Diblokir `robots.txt`
- **Konteks:** `02_SRS.md` dan `activity-seo-audit.mmd` menyebut halaman yang diblokir `robots.txt` ditandai `blocked/not audited`, tetapi daftar enum awal hanya memuat 6 status (`queued`, `running`, `completed`, `partial`, `failed`, `cancelled`).
- **Keputusan:** Menambahkan status `blocked` pada enum `AuditStatus` (PHASE 2/5) disertai `error_code = ROBOTS_BLOCKED`, agar halaman yang diblokir kebijakan `robots.txt` terbedakan jelas dari kegagalan teknis jaringan (`failed`).

## DEC-005 — Hak Akses Arsip Artikel (`DELETE /articles/{article}`)
- **Konteks:** `01_PRD.md` menyebut SEO Staff mengelola artikel (tambah/edit/arsip), sedangkan `13_API_ROUTE_SPEC.md` membatasi `DELETE /articles/{article}` khusus `admin`.
- **Keputusan (Prinsip Least Privilege):** Mengikuti `13_API_ROUTE_SPEC.md` secara default — hanya `admin` yang dapat mengarsipkan (`DELETE`) artikel, sedangkan `seo_staff` dapat menambah dan mengedit artikel. Keputusan ini dikelola terpusat di `ArticlePolicy` sehingga mudah diubah bila pemilik proyek menginginkan `seo_staff` juga dapat mengarsipkan artikel.

## DEC-006 — Autentikasi & Registrasi Publik
- **Konteks:** Aplikasi ini adalah sistem internal perusahaan (`01_PRD.md`, `Prompt-Master.md` Bagian 7).
- **Keputusan:** Menggunakan autentikasi session-based Laravel kustom (tanpa starter kit React/Vue/Livewire/Tailwind), **tanpa registrasi publik**, dengan rate limiting pada endpoint login, proteksi akun nonaktif (`is_active = false`) baik saat login maupun pada sesi aktif melalui middleware `EnsureUserIsActive`, serta pembuatan akun awal melalui seeder lokal/Artisan command tanpa password produksi hardcoded.

## DEC-007 — Tipografi Neobrutalism
- **Konteks:** `11_UI_UX_GUIDELINE.md` menyarankan satu keluarga font utama antara `Plus Jakarta Sans` atau `Space Grotesk`.
- **Keputusan:** Memilih **Plus Jakarta Sans** sebagai font utama UI (dibundel lokal via `@fontsource/plus-jakarta-sans` agar tetap konsisten tanpa bergantung pada CDN eksternal saat offline/intranet), dilengkapi fallback `system-ui, sans-serif`.

## DEC-008 — Pemisahan Data Testing & Database Lokal
- **Konteks:** Test suite otomatis (`php artisan test`) harus cepat, terisolasi, dan tidak pernah menyentuh data database MySQL lokal/perusahaan.
- **Keputusan:** `phpunit.xml` dikonfigurasi menggunakan `sqlite` `:memory:` untuk unit/feature test cepat, sementara konfigurasi aplikasi `.env` dan `.env.example` menggunakan MySQL (`seo_tracker`). Pengujian migrasi MySQL aktual diverifikasi langsung saat service MySQL lokal aktif.

## DEC-009 — Integrasi Google OAuth 2.0 & GSC API via Laravel HTTP Client
- **Konteks:** `18_DEVELOPMENT_SETUP.md` dan `Prompt-Master.md` memperbolehkan `google/apiclient` atau integrasi resmi lain yang kompatibel dengan PHP 8.3+ dan Laravel 13.
- **Keputusan:** Menggunakan Laravel HTTP Client (Guzzle 8.6) secara langsung terhadap endpoint resmi Google OAuth 2.0 (`accounts.google.com/o/oauth2/v2/auth`, `oauth2.googleapis.com/token`, `oauth2.googleapis.com/revoke`) dan Search Console REST API v3 (`googleapis.com/webmasters/v3/sites` & `searchAnalytics/query`).
- **Dampak:** Bebas dari risiko konflik dependency vendor raksasa (`google/apiclient-services` ~60MB), 100% dapat diuji dengan `Http::fake()` tanpa kredensial produksi, dan kontrol penuh atas redaksi token, refresh token, serta parameter `type` resmi.

### DEC-010 — Export PDF (`barryvdh/laravel-dompdf`) & Excel (`phpoffice/phpspreadsheet`) Formula-Safe
- **Tanggal:** 2026-12-07
- **Keputusan:** Menggunakan `barryvdh/laravel-dompdf` (`isRemoteEnabled = false` agar DomPDF tidak melakukan HTTP request keluar/SSRF) untuk ekspor PDF, dan `phpoffice/phpspreadsheet` langsung (alih-alih `maatwebsite/excel`) untuk ekspor `.xlsx` dengan sanitasi OWASP formula injection (`SpreadsheetCellSanitizer`) serta `DataType::TYPE_STRING` eksplisit pada seluruh sel teks.
- **Alasan:** `phpoffice/phpspreadsheet` bebas ketergantungan versi Laravel 13 dan memberi kontrol penuh atas tipe sel (`TYPE_STRING` vs `TYPE_NUMERIC`) sehingga payload seperti `=CMD(...)`, `+1`, `-1`, `@SUM(...)`, `\t`, atau `\r` dari judul/URL/query eksternal dinetralkan secara deterministik.
- **Dampak:** Ekspor PDF dan `.xlsx` kompatibel penuh dengan Laravel 13, aman dari formula injection dan SSRF, serta mudah diuji secara otomatis di PHPUnit.
