# Keyword Monitor (Beta) — SEO TRACKER

**Status Fitur:** `BETA`

**Keyword Monitor** adalah modul pemantauan performa keyword organik pada **SEO TRACKER** yang memanfaatkan integrasi **Google Search Console (GSC) API** (`webmasters.readonly`) yang sudah tersedia, tanpa scraping Google Search dan tanpa layanan rank tracker berbayar.

---

## 1. Sumber Data & Pemisahan Metrik (Penting)

Untuk menjaga akurasi terhadap data sumber Google Search Console, sinkronisasi memisahkan dua jenis pengambilan data secara eksplisit (`type = web`, `dataState = final`) dengan pagination penuh (`rowLimit = 25000`, `startRow` bertahap sampai seluruh halaman respons diambil):

1. **Performa Keyword Tingkat Website (`Posisi Website`)**
   - Dimensi GSC API: `['query', 'date']`
   - Disimpan ke tabel `keyword_daily_metrics`.
   - Digunakan untuk posisi rata-rata keyword pada tingkat properti website, total clicks/impressions/CTR keyword, kartu ringkasan halaman Google, dan perbandingan perubahan posisi antar periode.
2. **Performa Artikel per Keyword (`Posisi Artikel`)**
   - Dimensi GSC API: `['query', 'page', 'date']`
   - Disimpan ke tabel `keyword_page_metrics`.
   - Digunakan khusus untuk mengetahui daftar URL/artikel yang muncul bagi suatu keyword beserta posisi rata-rata masing-masing URL. **Tidak pernah** dijumlahkan atau dirata-ratakan ulang menjadi Posisi Website.

### Keterbatasan Data GSC
- Posisi yang ditampilkan adalah **average position** dari Google Search Console, **bukan ranking real-time**. Hasil pencarian aktual dapat berbeda berdasarkan lokasi, perangkat, waktu, dan konteks pencarian.
- Kombinasi dimensi `query + page` di Google Search Console dapat kehilangan sebagian baris akibat batas pemrosesan dan privasi/anonimisasi query GSC; karena itu total metrik artikel belum tentu sama persis dengan total tingkat website, dan pagination penuh tidak berarti seluruh data internal Google selalu diekspos.
- Data GSC memiliki jeda finalisasi (umumnya ~2 hari waktu Pacific Time), sehingga sinkronisasi menggunakan rentang tanggal final (`PT - 2 hari`) dan tidak pernah menganggap hari yang belum tersedia sebagai nilai nol.
- Query GSC **tidak pernah** disalin otomatis sebagai Focus Keyword artikel.

---

## 2. Rumus Agregasi & Aturan Klasifikasi Halaman Google

### Rumus Agregasi Periode
Untuk menggabungkan baris harian dengan ruang lingkup identik (`connection_id`, `property_hash`, `search_type`):
- **Average Position (berbobot impresi):**
  `SUM(avg_position × impressions) / SUM(impressions)` *(bukan rata-rata aritmetika biasa dari posisi harian)*.
- **CTR:**
  `SUM(clicks) / SUM(impressions)` *(bukan rata-rata CTR harian)*.
- **Clicks & Impressions:**
  Penjumlahan langsung dari baris unik yang tidak tumpang tindih.

### Aturan Halaman Google (Berdasarkan Nilai Desimal Asli)
Nilai posisi desimal asli selalu disimpan utuh di database dan digunakan langsung untuk klasifikasi halaman Google. Pembulatan (`PHP_ROUND_HALF_UP`) hanya digunakan untuk label perkiraan ranking (`Sekitar #N`):

| Posisi Rata-rata Asli | Tampilan Halaman | Perkiraan Ranking | Contoh |
|---|---|---|---|
| `1.0 – 10.0` | Halaman 1 | `Sekitar #1` – `Sekitar #10` | `3.4` → Halaman 1 (`Sekitar #3`) |
| `> 10.0 – 20.0` | Halaman 2 | `Sekitar #10` – `Sekitar #20` | `10.4` → Halaman 2 (`Sekitar #10`); `19.6` → Halaman 2 (`Sekitar #20`) |
| `> 20.0 – 30.0` | Halaman 3 | `Sekitar #20` – `Sekitar #30` | `25.2` → Halaman 3 (`Sekitar #25`) |
| `> 30.0` | `30+` | `30+` | `35.8` → `30+` |
| `null` / tidak tersedia | Tidak tersedia | `—` *(tidak dianggap `30+`)* | `null` → Tidak tersedia |

Keyword dengan posisi `> 30` tetap disimpan penuh di database dan ditampilkan sebagai `30+`.

### Perbandingan Perubahan Posisi
- Membandingkan periode aktif (default 7 hari terakhir yang memiliki data) dengan periode sebelumnya yang memiliki **panjang hari sama, tidak tumpang tindih, dan `search_type` identik**.
- Angka posisi lebih kecil berarti performa lebih baik:
  - **Naik:** posisi membaik (`delta >= 0.2`)
  - **Turun:** posisi memburuk (`delta <= -0.2`)
  - **Stabil:** perubahan `< 0.2`
  - **Data baru:** periode sebelumnya memiliki data situs, tetapi belum ada untuk keyword tersebut (tidak pernah dianggap naik dari `30+`)
  - **Data pembanding tidak tersedia:** data periode sebelumnya belum cukup untuk dibandingkan

---

## 3. Struktur Database & Audit Sinkronisasi

Migrations:
- `database/migrations/2026_12_12_000200_create_keyword_monitor_tables.php`
- `database/migrations/2026_12_12_000300_enhance_keyword_monitor_accuracy_and_audit_fields.php`

1. **`keyword_sync_histories`** — mencatat histori dan diagnostik audit sinkronisasi:
   - `sync_type` (`manual`/`automatic`), `status` (`queued`/`running`/`completed`/`failed`), `property_url`, `search_type`, `dimensions_used`, `start_date`, `end_date`, `latest_data_date`.
   - Diagnostik audit aman (tanpa token/credential): `requests_count`, `rows_received`, `rows_saved`, `rows_updated`, `duplicates_prevented`, `fetch_completed`, `duration_ms`, `keywords_processed`, `pages_processed`, `audit_metadata`, serta `error_message` aman.
2. **`keyword_daily_metrics`** — metrik harian tingkat website (`connection_id`, `property_hash`, `search_type`, `query`, `query_hash`, `data_date`, `clicks`, `impressions`, `ctr`, `avg_position`), unique pada `(connection_id, property_hash, search_type, query_hash, data_date)`.
3. **`keyword_page_metrics`** — relasi harian `query + page` (`connection_id`, `property_hash`, `search_type`, `query`, `query_hash`, `page_url`, `page_url_hash`, `article_id`, `page_title`, `clicks`, `impressions`, `ctr`, `avg_position`, `data_date`), unique pada `(connection_id, property_hash, search_type, query_hash, page_url_hash, data_date)`. Mendukung 1 keyword ke banyak artikel tanpa duplikasi melalui upsert idempotent.

Data lama dan histori sinkronisasi tidak pernah dihapus apabila sinkronisasi terbaru gagal atau saat dilakukan reprocessing ulang.

---

## 4. Scheduler, Queue, Sinkronisasi Manual & Reprocessing Data Lama

- **Sinkronisasi Otomatis Mingguan:** Terdaftar pada Laravel Scheduler ([routes/console.php](../routes/console.php)) setiap **Senin pukul 03:00** sesuai `APP_TIMEZONE` (`Asia/Jakarta`) melalui command `app:dispatch-keyword-monitor-sync` dengan `withoutOverlapping()`.
- **Queue Processing:** Job `App\Jobs\SyncKeywordMonitorJob` berjalan pada `QUEUE_CONNECTION=database` (`tries=3`, `timeout=180`, `backoff=[15, 45, 90]`) dengan proteksi `Cache::lock` dan pengecekan status `queued`/`running` untuk mencegah duplikasi sinkronisasi bersamaan.
- **Sinkronisasi Manual / Reprocessing Aman:**
  - Via UI: buka menu **Keyword Monitor** (`/keywords`) → klik **Update Sekarang** (Admin & SEO Staff).
  - Via CLI:
    ```bash
    php artisan app:dispatch-keyword-monitor-sync --type=manual
    ```
  - Menjalankan ulang sinkronisasi akan menimpa metrik pada periode yang sama secara **idempotent** menggunakan data terpisah (`query, date` dan `query, page, date`) tanpa menghapus histori lama. Untuk rentang historis di luar jendela 28 hari default yang tidak lagi ada di GSC atau tidak disinkronkan ulang, data lama tetap dipertahankan sebagaimana adanya tanpa fabrikasi data.
- **Menjalankan Worker & Scheduler di Lokal:**
  ```bash
  php artisan queue:work database --queue=default --tries=3 --timeout=180 --sleep=3
  php artisan schedule:work
  ```
