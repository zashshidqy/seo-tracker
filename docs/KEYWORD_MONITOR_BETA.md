# Global UX Navigation & Keyword Monitor (Beta) — SEO TRACKER

**Status Fitur Keyword Monitor:** `BETA`  
**Biaya Layanan Tambahan:** **`\$0` (100% Gratis — Tanpa SERP API Berbayar, Tanpa Free Trial Berbayar, Tanpa Scraping Google)**

---

## 1. Struktur Navigasi Global (Information Architecture)

Navigasi sidebar disusun berdasarkan tujuan dan alur kerja pengguna (hanya **Keyword Monitor** yang menampilkan badge `BETA`):

| Grup Menu | Menu | Tujuan Utama |
|---|---|---|
| **Menu Utama** | Dashboard | Ringkasan kondisi SEO, skor audit terbaru, performa GSC, status koneksi, dan aktivitas terakhir. |
| **Konten** | Articles | Pengelolaan daftar artikel website perusahaan, Focus Keyword Yoast, dan pemicu audit SEO. |
| **SEO Tools** | SEO Checker | Daftar snapshot audit SEO on-page (21 aturan, coverage, dan detail isu per artikel). |
| **SEO Tools** | Audit History | Perbandingan dua snapshot audit dari artikel yang sama untuk memverifikasi progres perbaikan. |
| **SEO Tools** | SEO Issues | Daftar dan tindak lanjut isu SEO berdasarkan tingkat keparahan (Critical–Low). |
| **SEO Tools** | AI SEO Assistant | Analisis optimasi konten berbantuan AI berbasis kuota pengguna. |
| **SEO Tools** | AI Usage & Credits | Ringkasan pemakaian kuota harian AI pribadi. |
| **Search Performance** | GSC Performance | Laporan performa Google Search Console (Clicks, Impressions, CTR, Average Position) dengan preset dimensi. |
| **Search Performance** | Keyword Monitor **[BETA]** | Pemantauan keyword terpadu 4 tab: Overview, Manage Keywords, Manual SERP Checks, dan History. |
| **Reports** | SEO Reports | Pratinjau dan ekspor laporan SEO & GSC ke PDF / Excel. |
| **Configuration** | Google Connection | Pengaturan OAuth 2.0 read-only & properti Google Search Console (Admin). |
| **Configuration** | Settings | Domain allowlist, URL sitemap WordPress, dan batas crawler aman (Admin). |
| **Configuration** | User Management / Operations / AI Admin | Pengelolaan pengguna, queue monitor, dan governance kuota AI (Admin). |
| **Configuration** | Profil Saya | Informasi akun dan perubahan kata sandi pengguna. |

Sidebar mendukung tombol **collapse** pada desktop (`localStorage`) dan **mobile drawer** dengan penguncian scroll halaman pada layar tablet/mobile.

---

## 2. Keyword Monitor (Beta) — Dua Sumber Data Gratis yang Terpisah

Keyword Monitor menggabungkan dua sumber data yang **100% gratis** namun **dipisahkan secara tegas** agar tidak menyesatkan:

1. **Google Search Console API (Otomatis Mingguan — Gratis)**
   - Menampilkan `Clicks`, `Impressions`, `CTR`, dan **`Posisi Rata-rata GSC (Average Position)`**.
   - Terjadwal otomatis setiap **Senin pukul 03:00 (`Asia/Jakarta`)** via Laravel Scheduler (`app:dispatch-keyword-monitor-sync`) dan diproses melalui queue worker.
   - Menggunakan 2 query terpisah: `['query', 'date']` (**Posisi Website**) dan `['query', 'page', 'date']` (**Posisi Artikel**).
2. **Manual SERP Verification (`Hasil Observasi Manual` — Gratis)**
   - Pengguna membuka pencarian Google secara langsung melalui tombol **`Periksa di Google`** (`https://www.google.com/search?q=...&gl=id&hl=id&pws=0`) — **tidak ada scraping otomatis** dan **tidak ada API berbayar**.
   - Pengguna mencatat hasil pengamatan posisi organik (angka bulat **1–30**) secara terpisah untuk **Desktop** dan **Mobile**.

---

## 3. Cara Mengelola Keyword & Mencatat Ranking Manual

### A. Mengelola Keyword (Tab `Manage Keywords`)
1. Buka **Keyword Monitor** → tab **Manage Keywords** → klik **`+ Tambah Keyword`**.
2. Isi **Keyword** (wajib), **Target URL** (opsional, harus berasal dari domain perusahaan pada *Allowed Hosts*), aktifkan monitoring **Desktop** dan/atau **Mobile**, serta catatan opsional.
3. Konfigurasi default otomatis: Negara **Indonesia (ID)**, Lokasi **Indonesia (Umum)**, Bahasa **Indonesian (`id`)**, batas **30 hasil organik**, biaya **Gratis**.
4. Keyword duplikat dengan konfigurasi sama ditolak. Menghapus keyword menggunakan soft-delete sehingga histori observasi manual tetap aman.

### B. Pemeriksaan & Pencatatan Manual (Tab `Manual SERP Checks`)
1. Klik **`Periksa di Google`** pada perangkat yang sesuai (Desktop di komputer, Mobile di perangkat mobile; disarankan mode penyamaran / incognito).
2. **Aturan Penghitungan Organik (1–30):**
   - Hitung **hanya hasil organik standar** urutan 1 sampai 30.
   - **Jangan menghitung** iklan (*Sponsored/Ads*), *People Also Ask*, *Knowledge Panel*, peta lokal, atau *Related Searches*.
   - Jika beberapa URL website muncul, catat semuanya memakai tombol **`+ Tambah URL Lain`** — posisi organik terkecil otomatis menjadi posisi terbaik domain.
   - Jika tidak muncul dalam 30 hasil organik, pilih status **`Tidak ditemukan dalam 30 hasil`** (bukan `#31`).
3. Simpan formulir. Setiap catatan tersimpan sebagai snapshot permanen berlabel **`Hasil Observasi Manual`** tanpa menimpa histori sebelumnya.

### C. Riwayat Terpisah (Tab `History`)
- Histori **Desktop** dan **Mobile** selalu dipisahkan pada tab masing-masing.
- Perubahan posisi (Naik/Turun/Stabil) hanya dibandingkan terhadap observasi sebelumnya pada **perangkat dan konfigurasi yang identik**.
- Histori sinkronisasi otomatis GSC ditampilkan terpisah di bagian bawah tab History.

---

## 4. Batasan Akurasi & Database

- **Batasan Akurasi:** Hasil observasi manual mencerminkan hasil pencarian yang terlihat pada sesi browser pengguna saat diperiksa. Pengaturan negara Indonesia umum tidak menjamin urutan yang identik di setiap kota/daerah atau akun Google lain. Sementara itu, GSC Average Position adalah rata-rata agregat historis dari seluruh impresi.
- **Konfirmasi Biaya:** Tidak ada integrasi SERP API berbayar, tidak ada free trial berbayar, dan tidak ada scraping otomatis ke Google.
- **Database (Migration Aditif Aman):**
  - `managed_keywords`, `keyword_tracking_configurations`, `serp_rank_snapshots` (kolom `source_type`, `recorded_by`, `notes`), dan `manual_serp_result_urls` (migration `2026_12_12_000500_add_manual_serp_verification_tables.php`).
  - Tabel GSC (`keyword_daily_metrics`, `keyword_page_metrics`, `keyword_sync_histories`) dan seluruh data audit/artikel tetap utuh tanpa migration destruktif.
