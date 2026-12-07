# 02 — Software Requirements Specification (SRS)

## 1. Tujuan dokumen

Dokumen ini menetapkan kebutuhan fungsional, nonfungsional, aturan bisnis, dan acceptance criteria SEO TRACKER.

## 2. Lingkungan sistem

- Server-side: Laravel 13, PHP >= 8.3.
- UI: Laravel Blade, Bootstrap 5, custom CSS.
- Database: MySQL.
- Queue: database queue untuk MVP; Redis dapat dipertimbangkan bila volume bertambah.
- Scheduler: Laravel Scheduler.
- External services: Google Search Console API, WordPress public HTTP pages/sitemap.

## 3. Functional Requirements

| ID | Requirement | Acceptance |
|---|---|---|
| FR-001 | Authentication | Login/logout berjalan dan halaman terlindungi |
| FR-002 | Role access | Admin/SEO Staff/Management memperoleh hak yang sesuai |
| FR-003 | User management | Admin membuat, mengubah, menonaktifkan pengguna |
| FR-004 | Article CRUD | Artikel dapat dibuat, diperbarui, diarsipkan |
| FR-005 | URL validation | URL harus valid dan host sesuai allowlist |
| FR-006 | CSV import | Baris valid diimpor; baris invalid dilaporkan |
| FR-007 | Sitemap import | Sitemap index dan URL set diproses dengan batas aman |
| FR-008 | Queue audit | Audit diproses async dan status terlihat |
| FR-009 | HTML parsing | Elemen SEO dasar diekstrak dari HTML |
| FR-010 | Scoring | Score, coverage, checks, dan status audit disimpan |
| FR-011 | Issue tracking | Issue dapat dibuat, diubah status, dan dicatat riwayatnya |
| FR-012 | Audit history | Seluruh audit snapshot tetap tersedia |
| FR-013 | Google OAuth | OAuth state diverifikasi dan token disimpan terenkripsi |
| FR-014 | GSC property list | Sistem menampilkan properti yang dapat diakses |
| FR-015 | GSC query | Search Analytics API dipanggil dengan periode/dimensi/filter |
| FR-016 | GSC sync | Sync mencatat sukses, partial, atau gagal |
| FR-017 | Deduplication | Pengulangan sync tidak membuat duplikasi logical row |
| FR-018 | Performance UI | Dashboard menampilkan metrik dan filter yang benar |
| FR-019 | Reporting | PDF/Excel berisi data yang difilter |
| FR-020 | Activity logging | Aktivitas penting dicatat tanpa secret |
| FR-021 | Settings | Admin mengubah domain/sitemap/batas crawl yang diizinkan |

## 4. Non-Functional Requirements

### 4.1 Security
- Seluruh halaman internal wajib authentication.
- Authorization diterapkan di server, bukan hanya menyembunyikan menu.
- Password harus di-hash menggunakan mekanisme Laravel.
- Token Google dienkripsi at rest.
- CSRF, validasi input, output escaping, dan secure session diterapkan.
- Crawler menggunakan allowlist host, validasi DNS/IP, redirect validation, size limit, timeout, dan concurrency limit.
- Jangan log access token, refresh token, OAuth secret, atau data pribadi yang tidak diperlukan.

### 4.2 Reliability
- Proses audit/sync memakai queue.
- Job mempunyai retry policy dan batas percobaan.
- Error satu URL tidak menghentikan seluruh batch.
- Sync idempotent.
- Audit snapshot immutable setelah selesai; perubahan status issue dilakukan pada workflow terpisah.

### 4.3 Performance
- Pagination untuk tabel.
- Index database mengikuti filter utama.
- Crawl dijalankan async.
- Batasi jumlah URL per batch.
- Cache ringkasan dashboard bila query menjadi berat.

### 4.4 Usability
- Responsive.
- Bahasa UI Indonesia atau Inggris secara konsisten (pilih satu sebelum implementasi; default proyek: Bahasa Indonesia dengan istilah metrik GSC tetap Inggris).
- Loading, empty, success, partial, dan error state tersedia.
- Setiap skor menjelaskan komponennya.

### 4.5 Maintainability
- Business logic di Service/Action class, bukan Controller.
- SEO rules modular dan unit-testable.
- Konfigurasi melalui `.env` atau Settings dengan authorization.
- Migration dan seeder reproducible.

## 5. Business Rules

- Hanya URL dengan scheme HTTP/HTTPS dan host allowlisted yang dapat diproses.
- Crawler tidak mengikuti redirect ke host di luar allowlist.
- Halaman yang diblokir robots.txt tidak di-crawl; hasil dapat dicatat sebagai blocked/not audited.
- URL artikel unik setelah normalisasi yang konservatif.
- `NOT_APPLICABLE` dan `ERROR` bukan `FAIL`.
- Audit parsial harus menampilkan coverage.
- SEO Score adalah skor internal, tidak dicampur dengan clicks/impressions/position.
- Satu GSC row mempunyai identitas dari koneksi/properti, tipe laporan, rentang tanggal, schema dimensi, dan nilai dimensi.
- GSC response yang tidak menyertakan row untuk tanggal tertentu tidak otomatis berarti nol impression; UI membedakan data kosong, nol, dan belum tersedia.

## 6. Status proses

### Audit status
`queued`, `running`, `completed`, `partial`, `failed`, `cancelled`.

### Check status
`pass`, `warning`, `fail`, `not_applicable`, `error`.

### Issue status
`open`, `in_progress`, `resolved`, `ignored`.

### Sync status
`queued`, `running`, `completed`, `partial`, `failed`.

## 7. Acceptance criteria level sistem

- Akses role diuji melalui request langsung, bukan hanya UI.
- SSRF test menolak IP privat/loopback/link-local dan redirect berbahaya.
- Audit menyimpan detail checks dan coverage.
- GSC connection hanya mengambil properti yang diizinkan akun OAuth.
- Sync mengulang periode tanpa menambah duplikasi.
- GSC query dimensi dan tanggal tercatat sehingga data dapat diaudit.
- Report dapat direkonsiliasi dengan tampilan aplikasi.
