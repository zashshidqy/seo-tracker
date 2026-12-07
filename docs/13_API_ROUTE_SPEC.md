# 13 — Route & Application API Specification

## 1. Approach

MVP menggunakan Laravel web routes + Blade. Tidak perlu membangun backend REST API terpisah. Endpoint internal mengembalikan HTML/redirect atau JSON untuk kebutuhan interaksi tertentu.

## 2. Route matrix

| Method | Route | Permission | Fungsi |
|---|---|---|---|
| GET | `/dashboard` | authenticated | Dashboard |
| GET | `/articles` | admin, seo_staff, management(read) | Daftar artikel |
| GET/POST | `/articles/create`, `/articles` | admin, seo_staff | Tambah artikel |
| GET/PUT | `/articles/{article}/edit`, `/articles/{article}` | admin, seo_staff | Edit artikel |
| DELETE | `/articles/{article}` | admin | Arsip artikel |
| POST | `/articles/import/csv` | admin, seo_staff | Import CSV |
| POST | `/articles/import/sitemap` | admin, seo_staff | Dispatch import sitemap |
| POST | `/articles/{article}/audits` | admin, seo_staff | Dispatch audit |
| GET | `/audits` | authenticated | Audit history |
| GET | `/audits/{audit}` | authenticated | Audit detail |
| GET | `/seo-issues` | authenticated | Daftar issue |
| PATCH | `/seo-issues/{issue}` | admin, seo_staff | Ubah status issue |
| GET | `/performance` | authenticated | Dashboard GSC |
| GET | `/google/connect` | admin | Mulai OAuth |
| GET | `/google/callback` | OAuth state validated | Callback Google |
| POST | `/google/sync` | admin, seo_staff | Dispatch sync |
| POST | `/google/disconnect` | admin | Disconnect |
| GET | `/reports` | authenticated | Daftar laporan |
| GET | `/reports/export/pdf` | authenticated | Export PDF |
| GET | `/reports/export/excel` | authenticated | Export Excel |
| GET/POST | `/settings` | admin | Konfigurasi |
| GET/POST/PUT | `/users...` | admin | User management |

Sesuaikan route RESTful secara konsisten saat implementasi. Route sensitif wajib policy/middleware.

## 3. Validation examples

### Article create
- `title`: nullable string max 500.
- `url`: required URL, scheme http/https, host allowlist after parse.
- `focus_keyword`: nullable string max 255.
- `is_active`: boolean.

### Audit request
- Artikel harus aktif.
- Pengguna harus memiliki permission.
- Artikel harus berada pada domain allowlist.
- Audit duplikat yang sedang berjalan dapat ditolak atau digabungkan.

### GSC sync request
- `start_date`, `end_date`: valid date, start <= end.
- `report_type`: allowlisted supported values.
- `dimension_preset`: enum yang dipetakan server ke schema dimensi.
- Jangan izinkan request arbitrary dimension tanpa validasi.

## 4. Job response pattern

Untuk proses async, UI menerima job/audit/sync identifier dan status `queued`. Poll endpoint status secara terbatas atau gunakan refresh manual. Jangan menahan HTTP request sampai proses crawler selesai.

## 5. Error response conventions

- 401: belum login.
- 403: tidak berwenang.
- 404: resource tidak ditemukan.
- 422: input tidak valid.
- 429: rate limited.
- 500: unexpected server error (pesan aman; detail ada di log internal).

Jangan mengekspos stack trace, token, atau server path ke pengguna.
