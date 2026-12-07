# 06 — Database Dictionary

Semua nama tabel dan kolom berikut merupakan rancangan awal. Tipe data final harus disesuaikan dengan versi MySQL yang digunakan dan konvensi migration Laravel.

## 1. `users`

| Kolom | Tipe | Aturan | Keterangan |
|---|---|---|---|
| id | BIGINT unsigned | PK | ID pengguna |
| name | VARCHAR(150) | required | Nama |
| email | VARCHAR(190) | unique | Email login |
| password | VARCHAR(255) | required | Hash password |
| role | VARCHAR(30) | indexed | admin / seo_staff / management |
| is_active | BOOLEAN | default true | Status akun |
| email_verified_at | TIMESTAMP nullable | | Verifikasi email bila dipakai |
| remember_token | VARCHAR(100) nullable | | Fitur remember me |
| created_at / updated_at | TIMESTAMP | | Timestamp |

## 2. `articles`

| Kolom | Tipe | Aturan | Keterangan |
|---|---|---|---|
| id | BIGINT unsigned | PK | ID artikel |
| created_by | BIGINT unsigned | FK users | Pembuat |
| title | VARCHAR(500) | nullable | Judul yang diketahui |
| url | TEXT | required | URL input |
| normalized_url | VARCHAR(2048) | unique | URL hasil normalisasi konservatif |
| focus_keyword | VARCHAR(255) | nullable | Keyword target manual |
| source | VARCHAR(30) | default manual | manual/csv/sitemap/wp_api |
| is_active | BOOLEAN | default true | Status monitoring |
| last_audited_at | TIMESTAMP nullable | | Cache waktu audit terakhir; sumber kebenaran tetap audits |
| created_at / updated_at / deleted_at | TIMESTAMP | | Soft delete bila digunakan |

Normalisasi URL tidak boleh menghapus query parameter yang memengaruhi konten tanpa aturan eksplisit. Normalisasi minimum: trim whitespace, lowercase scheme/host, buang default port, normalisasi trailing slash secara konsisten, buang fragment. Simpan URL asli untuk audit/debug.

## 3. `audits`

| Kolom | Tipe | Aturan | Keterangan |
|---|---|---|---|
| id | BIGINT unsigned | PK | ID audit |
| article_id | BIGINT unsigned | FK articles, indexed | Artikel |
| user_id | BIGINT unsigned nullable | FK users | Peminta audit; null untuk jadwal otomatis |
| status | VARCHAR(20) | indexed | queued/running/completed/partial/failed/cancelled |
| seo_score | DECIMAL(5,2) nullable | 0–100 | Score hasil audit |
| coverage_pct | DECIMAL(5,2) | 0–100 | Persentase bobot yang berhasil dievaluasi |
| scoring_version | VARCHAR(30) | required | Versi rule/score saat audit |
| http_status | SMALLINT nullable | | Status HTTP akhir |
| final_url | TEXT nullable | | URL setelah redirect yang diizinkan |
| content_type | VARCHAR(150) nullable | | Tipe konten |
| error_code | VARCHAR(80) nullable | | Kode internal error |
| error_message | TEXT nullable | | Pesan aman, tanpa secret |
| started_at / completed_at | TIMESTAMP nullable | | Waktu proses |
| created_at / updated_at | TIMESTAMP | | Timestamp |

## 4. `audit_checks`

| Kolom | Tipe | Aturan | Keterangan |
|---|---|---|---|
| id | BIGINT unsigned | PK | ID check |
| audit_id | BIGINT unsigned | FK audits, indexed | Audit |
| category | VARCHAR(40) | indexed | metadata/content/keyword/image/link/technical |
| check_key | VARCHAR(80) | indexed | Contoh META_TITLE |
| status | VARCHAR(25) | | pass/warning/fail/not_applicable/error |
| score_awarded | DECIMAL(6,2) | default 0 | Poin diperoleh |
| score_possible | DECIMAL(6,2) | default 0 | Bobot yang berlaku |
| details | JSON nullable | | Nilai terstruktur non-sensitive |
| message | TEXT | | Ringkasan temuan |
| recommendation | TEXT nullable | | Saran tindakan |
| created_at / updated_at | TIMESTAMP | | Timestamp |

Tambahkan unique index `(audit_id, check_key)` agar satu rule tidak tercatat dua kali pada snapshot yang sama.

## 5. `seo_issues`

| Kolom | Tipe | Aturan | Keterangan |
|---|---|---|---|
| id | BIGINT unsigned | PK | ID issue |
| audit_id | BIGINT unsigned | FK audits | Sumber snapshot |
| issue_key | VARCHAR(80) | indexed | Rule yang memunculkan issue |
| severity | VARCHAR(20) | indexed | critical/high/medium/low |
| status | VARCHAR(20) | indexed | open/in_progress/resolved/ignored |
| title | VARCHAR(255) | required | Nama masalah |
| description | TEXT | | Penjelasan |
| recommendation | TEXT | | Rekomendasi |
| resolved_at | TIMESTAMP nullable | | Waktu status resolved |
| created_at / updated_at | TIMESTAMP | | Timestamp |

Issue baru dapat dibuat pada setiap audit snapshot. Bila ingin mengelompokkan issue lintas snapshot sebagai satu issue berkelanjutan, tambahkan konsep `issue_fingerprint`/`issue_threads` pada iterasi berikutnya; jangan menggabungkan secara heuristik tanpa spesifikasi.

## 6. `seo_issue_histories`

| Kolom | Tipe | Aturan | Keterangan |
|---|---|---|---|
| id | BIGINT unsigned | PK | ID history |
| seo_issue_id | BIGINT unsigned | FK seo_issues | Issue |
| user_id | BIGINT unsigned nullable | FK users | Aktor |
| old_status | VARCHAR(20) nullable | | Status sebelumnya |
| new_status | VARCHAR(20) | | Status baru |
| note | TEXT nullable | | Catatan |
| created_at | TIMESTAMP | | Waktu perubahan |

## 7. `gsc_connections`

| Kolom | Tipe | Aturan | Keterangan |
|---|---|---|---|
| id | BIGINT unsigned | PK | ID koneksi |
| user_id | BIGINT unsigned | FK users | Pengguna yang mengotorisasi |
| google_subject | VARCHAR(255) nullable | | Identifier Google bila tersedia/diizinkan |
| property_url | VARCHAR(2048) nullable | | Site URL persis seperti API |
| encrypted_token | LONGTEXT | required | JSON token terenkripsi di server |
| token_expires_at | TIMESTAMP nullable | | Masa berlaku access token |
| connected_at | TIMESTAMP | | Waktu koneksi |
| disconnected_at | TIMESTAMP nullable | | Waktu disconnect |
| created_at / updated_at | TIMESTAMP | | Timestamp |

Token harus di-encrypt sebelum disimpan. Jangan menaruh client secret di tabel ini. Client secret berasal dari secret manager/environment.

## 8. `gsc_sync_runs`

| Kolom | Tipe | Aturan | Keterangan |
|---|---|---|---|
| id | BIGINT unsigned | PK | ID sync run |
| connection_id | BIGINT unsigned | FK gsc_connections | Koneksi |
| property_url | VARCHAR(2048) | required | Snapshot property |
| report_type | VARCHAR(30) | required | web/image/video/news/discover/googleNews sesuai dukungan API |
| start_date | DATE | required | Awal periode API |
| end_date | DATE | required | Akhir periode API |
| dimension_schema | JSON | required | Daftar dimensi dan urutannya |
| data_state | VARCHAR(20) | default final | final/all sesuai pilihan |
| status | VARCHAR(20) | indexed | queued/running/completed/partial/failed |
| rows_received | INTEGER | default 0 | Jumlah baris API |
| error_code | VARCHAR(80) nullable | | Kode error |
| error_message | TEXT nullable | | Pesan aman |
| started_at / completed_at | TIMESTAMP nullable | | Waktu |
| created_at / updated_at | TIMESTAMP | | Timestamp |

## 9. `gsc_performance_rows`

| Kolom | Tipe | Aturan | Keterangan |
|---|---|---|---|
| id | BIGINT unsigned | PK | ID row |
| connection_id | BIGINT unsigned | FK gsc_connections | Koneksi |
| sync_run_id | BIGINT unsigned nullable | FK gsc_sync_runs | Sync run terakhir yang memperbarui row |
| property_url | VARCHAR(2048) | required | Property snapshot |
| report_type | VARCHAR(30) | required | Tipe pencarian |
| start_date / end_date | DATE | required | Rentang permintaan |
| dimension_schema | JSON | required | Urutan dimensi |
| dimensions | JSON | required | Nilai dimensi untuk row |
| dimensions_hash | CHAR(64) | required | SHA-256 canonical schema + dimensions |
| clicks | BIGINT unsigned | default 0 | Clicks |
| impressions | BIGINT unsigned | default 0 | Impressions |
| ctr | DECIMAL(12,10) | default 0 | CTR dalam bentuk rasio 0–1 |
| position | DECIMAL(12,4) nullable | | Average position dari API |
| created_at / updated_at | TIMESTAMP | | Timestamp |

Unique logical key: `(connection_id, property_url-prefix/hash, report_type, start_date, end_date, dimensions_hash)`. Karena indeks MySQL memiliki batas panjang, lebih baik simpan `property_hash` CHAR(64) dan gunakan unique index `(connection_id, property_hash, report_type, start_date, end_date, dimensions_hash)`. Hash harus dibentuk dari canonical JSON yang stabil dan juga memasukkan dimension schema.

Jangan memasukkan `sync_run_id` ke unique key karena sinkronisasi ulang harus memperbarui row yang sama, bukan menggandakan row.

## 10. `activity_logs`

Kolom: `id`, `user_id nullable`, `action`, `subject_type`, `subject_id`, `metadata JSON nullable`, `ip_hash nullable` (hindari menyimpan IP lengkap bila tidak dibutuhkan), `created_at`.

Jangan memasukkan token, password, secret, isi halaman penuh, atau data sensitif ke `metadata`.

## 11. `application_settings`

Kolom: `id`, `key unique`, `value`, `type`, `description nullable`, `updated_by nullable`, timestamps. Gunakan untuk domain allowlist, sitemap URL, crawl delay, batch size, dan konfigurasi non-secret. Jangan simpan OAuth client secret sebagai setting biasa.

## 12. Laravel standard tables

Tambahkan tabel bawaan yang diperlukan oleh auth, queue, session, cache, dan password reset sesuai kebutuhan. Tabel queue harus dipakai untuk memproses audit/sync asynchronous.
