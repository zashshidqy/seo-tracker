# Keyword Monitor (GSC) & SERP Ranking (Organic Ranking) — SEO TRACKER

**Biaya Tambahan:** **`Rp0` (100% Gratis — Tanpa SERP API Berbayar, Tanpa Free Trial, Tanpa Scraping Google)**

---

## 1. Perbedaan Keyword Monitor vs SERP Ranking

| Aspek | Keyword Monitor (`/keywords`) | SERP Ranking (`/serp-ranking`) **[BETA]** |
|---|---|---|
| **Tujuan** | Memantau performa GSC + referensi Ranking Organik & Halaman dari SERP Ranking | Mengelola keyword manual & mencatat **Organic Ranking** artikel |
| **Metrik Utama** | `Ranking Organik`, `Halaman`, `Clicks`, `Impressions`, `CTR`, `Artikel`, `Terakhir Diperbarui` | `Organic Ranking` integer (`#1`–`#30`, `30+`) per artikel/URL |
| **Average Position** | **Tidak ditampilkan sebagai ranking & tidak pernah dipakai sebagai fallback** | **Tidak pernah digunakan** (tidak ada fallback ke GSC) |
| **Pembaruan** | GSC: Manual & Mingguan (Senin 03:00 `Asia/Jakarta`); Ranking: dari snapshot SERP manual | Observasi Manual oleh pengguna (`Periksa di Google` → `Catat`) |
| **Perangkat** | Segmented control **Desktop** (default) / **Mobile** (`Indonesia (Nationwide)`, `id`) | **Desktop** dan **Mobile** terpisah penuh (tidak pernah dirata-ratakan) |

Keyword GSC dipetakan ke SERP Ranking melalui pencocokan exact setelah trim whitespace dan case-insensitive (`hashQuery` = `hashKeyword`, tanpa fuzzy matching). Status ranking dipisahkan secara eksplisit: **`Belum Dilacak`** (dengan aksi `Tambahkan ke SERP Ranking`), **`Belum Diperiksa`**, **`#N`**, **`30+`** (`3+ / Di luar 3 halaman pertama`), **`Belum Lengkap`**, **`Gagal Diperiksa`**, serta penanda **`Perlu Diperiksa Ulang`** untuk snapshot >7 hari.

---

## 2. Definisi Organic Ranking & Pengecualian Iklan (Sponsored)

**Organic Ranking** adalah urutan listing organik standar website perusahaan pada hasil pencarian Google Indonesia (`gl=id`, `hl=id`, Indonesia umum).

### Elemen yang WAJIB Diabaikan (Tidak Dihitung):
- **Iklan / Sponsored / Sponsored Results / Ads / Advertisement**
- **People Also Ask** & **Related Searches**
- **Knowledge Panel** & **Navigasi Google**
- **Google Maps / Local Pack**
- **Image Carousel**, **Video Carousel**, & **AI Overview**

> Rich result organik yang merupakan listing halaman website standar tetap dihitung sebagai listing organik sesuai URL tujuannya.

### Contoh Penghitungan:
- Sponsored Result #1 → *diabaikan*
- Organic website lain → **#1**
- Organic website lain → **#2**
- Organic artikel perusahaan → **#3** *(bukan #4!)*

---

## 3. Aturan Batas 30 Hasil & Klasifikasi Halaman

Klasifikasi halaman menggunakan blok **10 listing organik per halaman**:

| Organic Ranking | Tampilan | Halaman |
|---|---|---|
| `1 – 10` | `#1` – `#10` | Halaman 1 (`1`) |
| `11 – 20` | `#11` – `#20` | Halaman 2 (`2`) |
| `21 – 30` | `#21` – `#30` | Halaman 3 (`3`) |
| Tidak ditemukan setelah **30 hasil organik** diperiksa | `30+` (`not_found_within_limit`) | `30+` |
| Pemeriksaan belum mencapai 30 hasil | `Belum diperiksa lengkap` (`incomplete_check`) | `—` *(tidak dianggap `30+`)* |
| Pemeriksaan gagal | `Gagal diperiksa` (`failed`) | `—` *(tidak dianggap `30+`)* |
| Belum pernah diperiksa | `Belum diperiksa` | `—` |

Nilai desimal (`3.4`), `0`, atau `31` ditolak oleh validasi server.

---

## 4. Pemetaan URL Artikel, Data Lama, & Batasan

- **Pemetaan URL (`OrganicSerpRankingCalculator` & `ManualSerpCheckService`):** Mencocokkan berdasarkan **Exact URL → Canonical URL terverifikasi → Normalisasi URL aman (`UrlNormalizer`)** pada domain perusahaan (*Allowed Hosts*). Tidak pernah mencocokkan berdasarkan kemiripan judul atau slug. Setiap artikel memiliki posisinya sendiri; posisi Target URL tidak pernah diganti ranking domain.
- **Data Lama:** Seluruh histori GSC (`keyword_daily_metrics`, `keyword_page_metrics`) tetap tersimpan aman di database tanpa `migrate:fresh`/`db:wipe`, tetapi tidak pernah dikonversi atau dibulatkan menjadi Organic Ranking. Snapshot lama dengan `source_type != manual_observation` otomatis diabaikan dan ditandai untuk pemeriksaan ulang manual.
- **Batasan:** Satu sesi observasi mencerminkan kondisi pencarian Google saat diperiksa, bukan jaminan urutan identik di seluruh kota/daerah di Indonesia.
