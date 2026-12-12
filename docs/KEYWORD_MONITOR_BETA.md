# Keyword Monitor & SERP Rank Tracking (Beta) — SEO TRACKER

**Status Fitur:** `BETA`

Modul **Keyword Monitor** pada **SEO TRACKER** kini memiliki dua sistem yang **berjalan terpisah secara tegas**:
1. **SERP Rank Tracking & Manage Keywords (Beta)** — melacak posisi organik aktual Google Indonesia (**Desktop** & **Mobile** terpisah, kedalaman 30 hasil organik, angka bulat) untuk keyword yang diinput manual melalui **SERP API** (`SerpRankProviderInterface`).
2. **Google Search Console (GSC) Performance Monitor (Beta)** — memantau clicks, impressions, CTR, dan average position historis dari GSC API (`webmasters.readonly`).

Kedua sumber memiliki metode pengukuran berbeda dan **GSC Average Position tidak pernah dipakai sebagai fallback ranking SERP**.

---

## 1. SERP Rank Tracking — Konfigurasi & Provider

### Konfigurasi Default (Semua Keyword Baru)
| Pengaturan | Nilai Default |
|---|---|
| Search Engine | Google |
| Country | Indonesia (`ID`) |
| Location | **`Indonesia (Nationwide)`** *(bukan Jakarta; tidak menggunakan koordinat/lokasi browser)* |
| Language | Indonesian (`id`) |
| Device | **Desktop** dan **Mobile** (konfigurasi, snapshot, & histori terpisah) |
| Search Depth | **30 hasil organik** |
| Ranking Display | **Angka bulat (integer)** — `#1` s.d. `#30`, `30+`, `Tidak ditemukan`, `Gagal diperiksa` |
| Jadwal Otomatis | Mingguan — setiap **Senin pukul 03:30** (`APP_TIMEZONE`) via Laravel Scheduler & Queue |
| Update Manual | Aktif (`Update Desktop`, `Update Mobile`, `Update Keduanya`, single/all keyword) |

### Perbandingan Audit Provider SERP
| Provider | Indonesia Nationwide | Desktop & Mobile | Depth 30 | Estimasi Tarif | Status Dukungan |
|---|---|---|---|---|---|
| **DataForSEO** (`v3/serp/google/organic/live/regular`) *(Default)* | Ya — official `location_code = 2360` | Ya (`desktop`, `mobile`) | Ya (`depth: 30`, 3x base) | Pay-as-you-go: `\$0.0060`/req Live (`\$0.0018` Standard Queue) | Didukung (`SERP_PROVIDER=dataforseo`) |
| **SerpApi** (`engine=google`) *(Alternatif)* | Ya (`gl=id`, `hl=id`, `location=Indonesia`, `google_domain=google.co.id`) | Ya (`desktop`, `mobile`) | Ya (`num=30`, 1 kredit/search) | Free `250/bulan`, Starter `\$25/bln` (`1.000` req = `\$0.025`/req) | Didukung (`SERP_PROVIDER=serpapi`) |
| **Serper.dev** | Ya (`gl=id`, `hl=id`) | **Tidak mendukung parameter `device`** | Ya (`num=30`) | Free `2.500` kredit | **Tidak dipilih** karena tidak memisahkan Desktop vs Mobile |

### Estimasi Penggunaan & Biaya API
Rumus: `Jumlah keyword aktif × jumlah perangkat aktif (maks. 2) × frekuensi pemeriksaan`
- Contoh `20 keyword aktif × 2 perangkat × 4 kali/bulan = 160 request/bulan`:
  - DataForSEO Live (depth 30): `160 × \$0.0060 = \$0.96/bulan`
  - SerpApi Free Tier (`250/bulan`): `\$0/bulan` (selama <= 250 req/bulan); Starter `\$25/bulan` untuk `1.000` req.

### Konfigurasi Environment (Backend-Only)
Credential **hanya disimpan di backend `.env`** dan tidak pernah dikirim ke JavaScript, HTML, atau log:
```env
SERP_PROVIDER=dataforseo
DATAFORSEO_LOGIN=
DATAFORSEO_PASSWORD=
# atau jika memakai SerpApi:
# SERP_PROVIDER=serpapi
# SERPAPI_API_KEY=
```
Apabila credential belum diisi, UI tetap berjalan untuk mengelola keyword manual dengan status **`Provider belum dikonfigurasi`** tanpa membuat ranking palsu.

---

## 2. Aturan Ranking SERP, Pemisahan Perangkat, & Identifikasi URL

- **Angka bulat tanpa desimal:** `#1`–`#10` (Halaman 1), `#11`–`#20` (Halaman 2), `#21`–`#30` (Halaman 3), `>30` (`30+`).
- **Tidak ditemukan dalam 30 hasil:** status `not_found_within_limit` → `Tidak ditemukan` (*"Tidak ditemukan dalam 30 hasil organik"*). Tidak pernah menampilkan `#31` saat kedalaman 30.
- **Request gagal:** status `failed` → `Gagal diperiksa`. Tidak pernah dianggap `30+` atau `Tidak ditemukan`.
- **Desktop vs Mobile:** selalu memiliki konfigurasi, snapshot, waktu cek, dan histori terpisah. Kegagalan pada salah satu perangkat tidak membatalkan perangkat lainnya. Fitur **Bandingkan Desktop vs Mobile** hanya menampilkan keduanya berdampingan tanpa merata-ratakan posisi.
- **Domain Ranking vs Article/Target URL Ranking:** seluruh URL domain perusahaan (berdasarkan Allowed Hosts) yang ditemukan disimpan pada `matched_urls` lengkap dengan posisi masing-masing dan penanda URL terbaik. Jika Target URL manual diisi, ranking Target URL dicatat terpisah dan tidak pernah digantikan oleh Domain Ranking. Pencocokan ke tabel `articles` hanya memakai normalisasi URL eksak (`UrlNormalizer`).

---

## 3. Menu Manage Keywords (CRUD Manual)

- Menu sidebar: **Manage Keywords** (`/manage-keywords`).
- Fitur: `+ Tambah Keyword`, Edit, Aktifkan/Nonaktifkan monitoring, Hapus (soft-delete sehingga histori snapshot tetap aman di arsip database), Periksa satu keyword / seluruh keyword aktif, serta halaman detail dengan grafik SVG tren histori terpisah (Desktop & Mobile) + panel Google Search Console terpisah.
- Validasi: keyword wajib, menolak duplikat keyword aktif pada ruang lingkup Indonesia (`ID`/`id`), Target URL opsional wajib valid dan termasuk domain perusahaan pada Allowed Hosts, dan keyword nonaktif dilewati oleh pemeriksaan otomatis mingguan.

---

## 4. Google Search Console Monitor (Tetap Aktif & Terpisah)

Integrasi GSC pada `/keywords` tetap berjalan penuh tanpa perubahan perilaku bisnis:
- **Posisi Website (`keyword_daily_metrics`):** diambil dari dimensi `['query', 'date']` (`type = web`, `dataState = final`).
- **Posisi Artikel (`keyword_page_metrics`):** diambil terpisah dari dimensi `['query', 'page', 'date']` (`type = web`, `dataState = final`).
- Agregasi periode menggunakan rata-rata berbobot impresi `SUM(avg_position × impressions) / SUM(impressions)` dan `CTR = SUM(clicks) / SUM(impressions)`.
- Klasifikasi halaman GSC menggunakan nilai desimal asli (`1.0–10.0` Hal 1, `>10.0–20.0` Hal 2, `>20.0–30.0` Hal 3, `>30.0` `30+`, `null` `Tidak tersedia`).

---

## 5. Struktur Database, Scheduler, & Queue

### Tabel SERP Rank Tracking (`2026_12_12_000400_create_serp_rank_tracking_tables.php`)
1. `managed_keywords` (soft deletes, unique active key pada `keyword_hash|country|language`, opsional `target_url` & `article_id`).
2. `keyword_tracking_configurations` (unique per `managed_keyword_id + search_engine + country_code + language_code + device` — memisahkan Desktop & Mobile).
3. `serp_rank_snapshots` (unique `snapshot_key` idempotent per run+config, menyimpan `domain_rank`, `target_url_rank`, `matched_urls` JSON, `provider_request_id`, `status`, `error_message`).
4. `serp_sync_histories` (histori batch manual/otomatis, `device_scope`, `api_requests_count`, `estimated_cost_usd`, `completed_checks`, `failed_checks`).

### Tabel GSC Monitor (`000200` & `000300`)
- `keyword_sync_histories`, `keyword_daily_metrics`, `keyword_page_metrics` (utuh tanpa penghapusan data lama).

### Scheduler & Queue (`routes/console.php`)
- `app:dispatch-keyword-monitor-sync` (GSC): setiap **Senin 03:00** `Asia/Jakarta` (`withoutOverlapping()`).
- `app:dispatch-serp-rank-sync` (SERP Desktop & Mobile): setiap **Senin 03:30** `Asia/Jakarta` (`withoutOverlapping()`).
- Jalankan worker & scheduler lokal:
  ```bash
  php artisan queue:work database --queue=default --tries=3 --timeout=300 --sleep=3
  php artisan schedule:work
  ```
