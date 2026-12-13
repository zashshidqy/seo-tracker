# Keyword Monitor & Article Performance (GSC-Only) — SEO TRACKER

**Sumber Data Tunggal:** **Google Search Console API (Read-Only, `Rp0`)**
Tanpa SERP API berbayar, tanpa layanan SERP pihak ketiga, tanpa scraping Google, tanpa input ranking manual, dan tanpa ranking buatan.

---

## 1. Struktur Menu & Pemisahan Dimensi

Di dalam grup **SEARCH PERFORMANCE**:

| Menu | Badge | Dimensi GSC | Tujuan |
|---|---|---|---|
| **GSC Performance** (`/performance`) | — | Ringkasan harian & agregat properti | Gambaran performa properti GSC secara menyeluruh |
| **Keyword Monitor** (`/keywords`) | `GSC` | `query` (`query + date`) | Memantau performa keyword pada tingkat website |
| **Article Performance** (`/article-performance`) | `GSC` | `query + page` (`query + page + date`) | Memantau performa setiap kombinasi keyword dan URL artikel secara terpisah |

---

## 2. Aturan Posisi Rata-rata (GSC)

- Nilai `position` dari Google Search Console API disimpan dan ditampilkan sebagai **desimal asli** (`Average Position (GSC)` / `Posisi Rata-rata`), misalnya `1.4`, `10.7`, `58.6`.
- Aplikasi **tidak** mengubah angka desimal menjadi posisi pasti (`#1`, `#11`) dan **tidak** mengklaim halaman Google aktual berdasarkan posisi rata-rata.
- Pengelompokan filter menggunakan label eksplisit:
  - `Rentang posisi rata-rata 1–10`
  - `Rentang posisi rata-rata 11–20`
  - `Rentang posisi rata-rata 21–30`
  - `Rentang posisi rata-rata di atas 30`
- Penjelasan UI wajib:
  > *"Posisi yang ditampilkan merupakan posisi rata-rata dari Google Search Console, bukan posisi aktual yang selalu sama pada setiap pencarian."*

---

## 3. Filter Perangkat & Negara

- Konfigurasi default: **Negara: Indonesia (`ID` → filter GSC `idn`)**, **Perangkat: Desktop** dan **Mobile** terpisah penuh.
- Desktop dan Mobile disinkronkan dalam request GSC API terpisah (`device=DESKTOP` dan `device=MOBILE`) dan disimpan pada partisi masing-masing di `keyword_daily_metrics` dan `keyword_page_metrics`.
- Data filter negara Indonesia bersifat agregat nasional dan tidak menjamin posisi yang sama di seluruh kota.

---

## 4. Agregasi, Sinkronisasi, & Batas GSC

- **CTR:** `SUM(clicks) / SUM(impressions)` dalam dimensi, perangkat, negara, dan periode yang sama.
- **Posisi Rata-rata multi-hari:** `SUM(position × impressions) / SUM(impressions)` (pembobotan impresi, bukan rata-rata aritmetika sederhana).
- **Sinkronisasi terpisah:** `sync_scope = keyword_monitor` dan `sync_scope = article_performance` memiliki status, lock deduplikasi, dan histori masing-masing. Kegagalan satu proses tidak menghapus data lama ataupun mengganggu proses lainnya.
- **Jadwal mingguan:** 1 scheduler Laravel (`app:dispatch-keyword-monitor-sync`, Senin 03:00 `Asia/Jakarta`) men-dispatch job queue untuk kedua scope.
- **Pagination API:** Menggunakan `rowLimit` (maks. `25.000`) dan `startRow` hingga respons selesai; batas privasi/sampling GSC dicatat pada `audit_metadata`.

---

## 5. Kebijakan Data Lama (Non-Destruktif)

- Seluruh data historis GSC tetap dipertahankan tanpa `migrate:fresh` atau `db:wipe`.
- UI, controller, form, dan service SERP manual sebelumnya telah dinonaktifkan; tabel legacy di database tidak dihapus secara destruktif untuk menjaga integritas histori.
