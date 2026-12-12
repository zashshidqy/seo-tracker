# Navigasi Global, Keyword Monitor (GSC), & SERP Ranking (Beta) — SEO TRACKER

**Biaya Tambahan:** **`Rp0` (100% Gratis — Tanpa SERP API Berbayar, Tanpa Free Trial Berbayar, Tanpa Scraping Google)**

---

## 1. Struktur Navigasi Global

Sidebar SEO TRACKER dikelompokkan berdasarkan alur kerja pengguna. Hanya menu **SERP Ranking** yang menyandang badge `BETA`:

| Grup Menu | Menu | Fungsi Utama |
|---|---|---|
| **Dashboard** | Dashboard | Ringkasan terpisah dari Google Search Console, Audit SEO Internal, dan aktivitas SERP Manual. |
| **Konten** | Article Management | Pengelolaan daftar artikel, Focus Keyword Yoast, dan pemicu audit SEO. |
| **SEO Tools** | SEO Checker | Daftar snapshot audit SEO on-page (21 aturan, coverage, detail isu). |
| **SEO Tools** | Audit History | Perbandingan dua snapshot audit artikel untuk memverifikasi progres perbaikan. |
| **SEO Tools** | SEO Issues | Daftar dan tindak lanjut isu SEO berdasarkan tingkat keparahan. |
| **SEO Tools** | AI SEO Assistant / AI Usage & Credits | Optimasi konten berbantuan AI dan pemakaian kuota pribadi. |
| **Search Performance** | GSC Performance | Analisis performa Google Search Console berdasarkan preset dimensi. |
| **Search Performance** | **Keyword Monitor** | Menu mandiri performa search query Google Search Console (Average Position, Clicks, Impressions, CTR, artikel terkait, sync mingguan). |
| **Search Performance** | **SERP Ranking** **[BETA]** | Menu mandiri pengelolaan keyword manual & pencatatan posisi organik artikel Google (angka bulat 1–30, Desktop & Mobile terpisah, Rp0). |
| **Reports** | Reports | Pratinjau dan ekspor laporan SEO & GSC (PDF / Excel). |
| **Configuration** | Google Connection / Settings / Users / Operations / AI Admin / Profil Saya | Integrasi OAuth, allowlist/sitemap, manajemen user, queue monitor, dan profil. |

---

## 2. Perbedaan Keyword Monitor vs SERP Ranking

Kedua menu **dipisahkan sepenuhnya** agar data agregat Google Search Console tidak pernah tercampur dengan observasi posisi artikel:

| Aspek | Keyword Monitor (`/keywords`) | SERP Ranking (`/serp-ranking`) **[BETA]** |
|---|---|---|
| **Sumber Data** | Google Search Console API (gratis, read-only) | Observasi Manual oleh pengguna (Rp0, tanpa scraping & tanpa API berbayar) |
| **Jenis Posisi** | **Average Position** (desimal rata-rata impresi, *bukan ranking real-time*) | **Posisi Organik Integer** (`#1` s.d. `#30` per artikel/URL) |
| **Pembaruan** | Manual (`Update Sekarang`) & Otomatis Mingguan (Senin 03:00 `Asia/Jakarta`) | Pemeriksaan Manual oleh pengguna + pengingat berkala |
| **Perangkat** | Agregat properti web GSC | **Desktop** dan **Mobile** terpisah penuh (snapshot & histori masing-masing) |
| **Pemetaan Artikel** | `query, date` (Posisi Website) terpisah dari `query, page, date` (Posisi Artikel) | Pencocokan URL eksak/canonical (`UrlNormalizer`); Target URL tidak pernah diganti ranking domain |

---

## 3. Panduan Menggunakan SERP Ranking (Manual & Gratis)

1. **Kelola Keyword:** Buka **SERP Ranking** → klik **`+ Tambah Keyword`**. Isi Keyword (wajib), Target URL (opsional, wajib domain perusahaan pada *Allowed Hosts*), aktifkan Desktop & Mobile, catatan opsional. Konfigurasi default: **Google · Indonesia (Umum) · Bahasa `id` · Batas 30 hasil organik · Rp0**.
2. **Periksa di Google:** Klik **`Periksa di Google`** pada perangkat yang sesuai (Desktop di komputer, Mobile di ponsel; disarankan mode penyamaran / incognito).
3. **Aturan Penghitungan Organik (1–30):**
   - Hitung **hanya hasil organik standar** urutan `#1` sampai `#30`.
   - **Jangan menghitung** iklan (*Sponsored/Ads*), *People Also Ask*, *Knowledge Panel*, atau *Related Searches*.
   - Posisi wajib **integer 1–30** (desimal seperti `3.4`, `0`, atau `31` ditolak sistem).
   - Jika beberapa URL website muncul, catat masing-masing URL dengan posisinya sendiri.
   - Jika tidak muncul dalam 30 hasil organik, pilih status **`Tidak ditemukan dalam 30 hasil`** (bukan `#31` atau `30+`).
4. **Histori & Perbandingan:** Setiap observasi disimpan sebagai snapshot permanen (`Hasil Observasi Manual`) tanpa menimpa histori lama. Perubahan posisi hanya dibandingkan terhadap **keyword, URL artikel, perangkat, negara, bahasa, dan metode yang identik**. Tab **Bandingkan Desktop vs Mobile** hanya menampilkan keduanya berdampingan tanpa merata-ratakan posisi.

---

## 4. Batasan Akurasi & Database

- **Batasan:** Pengaturan *Indonesia umum* bukan jaminan urutan identik di seluruh kota di Indonesia; hasil observasi manual mencerminkan sesi browser pengguna saat diperiksa. *Average Position* di GSC adalah rata-rata historis impresi.
- **Konfirmasi Biaya:** Tidak ada integrasi SERP API berbayar, tidak ada free trial berbayar, tidak ada saldo tersembunyi, dan tidak ada scraping otomatis ke Google.
- **Database Aman:** Menggunakan tabel `managed_keywords`, `keyword_tracking_configurations`, `serp_rank_snapshots`, `manual_serp_result_urls`, serta tabel GSC (`keyword_daily_metrics`, `keyword_page_metrics`, `keyword_sync_histories`) tanpa migration destruktif (`migrate:fresh`/`db:wipe` tidak pernah digunakan).
