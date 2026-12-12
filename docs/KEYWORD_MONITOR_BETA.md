# Keyword Monitor (Beta) — SEO TRACKER

**Status Fitur:** `BETA`

**Keyword Monitor** adalah modul pemantauan performa keyword organik pada **SEO TRACKER** yang memanfaatkan integrasi **Google Search Console (GSC) API** (`webmasters.readonly`) yang sudah tersedia, tanpa scraping Google Search dan tanpa layanan rank tracker berbayar.

---

## 1. Sumber Data & Keterbatasan (Penting)

- Sumber data berasal dari endpoint Google Search Analytics API dengan kombinasi dimensi **`query`**, **`page`**, dan **`date`** (`report_type = web`, `dataState = final`).
- Angka posisi yang ditampilkan adalah **Posisi Rata-rata (Average Position)** selama periode data aktif, **bukan ranking real-time** pada pencarian individu.
- Posisi rata-rata dapat berubah tergantung periode, perangkat, negara, dan personalisasi pencarian.
- Data GSC memiliki jeda finalisasi (umumnya ~2 hari waktu Pacific Time), sehingga sinkronisasi menggunakan rentang tanggal final (`PT - 2 hari`) dan tidak pernah menganggap hari yang belum tersedia sebagai nilai nol.
- Query GSC **tidak pernah** disalin otomatis sebagai Focus Keyword artikel.

---

## 2. Aturan Tampilan Ranking & Halaman Google

Nilai posisi asli (desimal) tetap disimpan utuh di database dan dipakai untuk perhitungan rata-rata berbobot impresi serta perbandingan periode. Pembulatan (`PHP_ROUND_HALF_UP`) hanya digunakan untuk tampilan:

| Posisi Rata-rata (Bulat) | Tampilan Halaman | Tampilan Ranking |
|---|---|---|
| `1 – 10` | Halaman 1 | `#1` – `#10` |
| `11 – 20` | Halaman 2 | `#11` – `#20` |
| `21 – 30` | Halaman 3 | `#21` – `#30` |
| `> 30` | `30+` | `30+` |
| `null` / tidak tersedia | Tidak tersedia | `—` *(tidak dianggap `30+`)* |

Keyword dengan posisi `> 30` tetap disimpan penuh di database dan ditampilkan sebagai `30+`.

### Perbandingan Perubahan Posisi
- Membandingkan periode aktif (default 7 hari terakhir yang memiliki data) dengan periode sebelumnya yang memiliki **panjang hari sama dan tidak tumpang tindih**.
- Angka posisi lebih kecil berarti performa lebih baik:
  - **Naik:** posisi membaik (`delta >= 0.2`)
  - **Turun:** posisi memburuk (`delta <= -0.2`)
  - **Stabil:** perubahan `< 0.2`
  - **Data baru:** periode sebelumnya memiliki data situs, tetapi belum ada untuk keyword tersebut
  - **Tidak tersedia:** data periode pembanding belum cukup

---

## 3. Struktur Database

Migration: `database/migrations/2026_12_12_000200_create_keyword_monitor_tables.php`

1. **`keyword_sync_histories`** — mencatat histori sinkronisasi (`sync_type`: `manual`/`automatic`, `status`: `queued`/`running`/`completed`/`failed`, `start_date`, `end_date`, `latest_data_date`, `rows_received`, `keywords_processed`, `pages_processed`, `error_message` aman).
2. **`keyword_daily_metrics`** — metrik harian per keyword (`connection_id`, `property_hash`, `query`, `query_hash`, `data_date`, `clicks`, `impressions`, `ctr`, `avg_position`), unique pada `(connection_id, property_hash, query_hash, data_date)`.
3. **`keyword_page_metrics`** — relasi harian `query + page` (`page_url`, `page_url_hash`, `article_id`, `page_title`, `clicks`, `impressions`, `ctr`, `avg_position`, `data_date`), unique pada `(connection_id, property_hash, query_hash, page_url_hash, data_date)`. Mendukung 1 keyword ke banyak artikel tanpa duplikasi (upsert idempotent).

Data lama tidak pernah dihapus apabila sinkronisasi terbaru gagal.

---

## 4. Scheduler, Queue & Sinkronisasi Manual

- **Sinkronisasi Otomatis Mingguan:** Terdaftar pada Laravel Scheduler ([routes/console.php](../routes/console.php)) setiap **Senin pukul 03:00** sesuai `APP_TIMEZONE` (`Asia/Jakarta`) melalui command `app:dispatch-keyword-monitor-sync` dengan `withoutOverlapping()`.
- **Queue Processing:** Job `App\Jobs\SyncKeywordMonitorJob` berjalan pada `QUEUE_CONNECTION=database` (`tries=3`, `timeout=180`, `backoff=[15, 45, 90]`) dengan proteksi `Cache::lock` dan pengecekan status `queued`/`running` untuk mencegah duplikasi sinkronisasi bersamaan.
- **Sinkronisasi Manual:**
  - Via UI: buka menu **Keyword Monitor** (`/keywords`) → klik **Update Sekarang** (Admin & SEO Staff).
  - Via CLI:
    ```bash
    php artisan app:dispatch-keyword-monitor-sync --type=manual
    ```
- **Menjalankan Worker & Scheduler di Lokal:**
  ```bash
  php artisan queue:work database --queue=default --tries=3 --timeout=180 --sleep=3
  php artisan schedule:work
  ```
