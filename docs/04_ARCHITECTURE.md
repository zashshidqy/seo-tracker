# 04 — Architecture & Data Flow

## 1. Architecture style

MVP menggunakan **modular monolith** Laravel. Satu aplikasi dan satu database, dengan pemisahan tanggung jawab berdasarkan module/service. Tidak menggunakan microservices.

## 2. Logical components

- **Presentation:** Blade, Bootstrap 5, custom Neobrutalism CSS, Chart.js.
- **Application:** Controllers, Form Requests, Policies, Jobs.
- **Domain services:** Article import, SEO crawler/parser/rules/scoring, GSC OAuth/query/sync, reporting.
- **Infrastructure:** MySQL, Laravel Queue, Scheduler, HTTP client, filesystem.
- **External:** WordPress public website/sitemap; Google Search Console API/OAuth.

## 3. Data flows

### 3.1 SEO Audit
1. Pengguna memilih artikel dan menekan Run Audit.
2. Controller memvalidasi permission dan status artikel.
3. Form Request/URL validator memastikan host dalam allowlist.
4. `RunSeoAuditJob` masuk queue.
5. Crawler mengecek robots policy, DNS/IP, redirect, content type, timeout, dan ukuran respons.
6. Parser mengekstrak elemen HTML.
7. Rule engine menghasilkan check records.
8. Scoring service menghitung score dan coverage.
9. Transaction menyimpan `audits`, `audit_checks`, dan `seo_issues`.
10. UI menampilkan status dan hasil.

### 3.2 Sitemap import
1. Admin menyimpan sitemap URL yang telah diverifikasi.
2. Import job mengambil XML.
3. Parser mendukung sitemap index dan urlset dengan batas jumlah, kedalaman, dan ukuran.
4. URL diekstrak, disaring menurut host allowlist dan aturan jenis URL.
5. URL dinormalisasi, dideduplikasi, lalu di-upsert menjadi artikel.
6. Baris yang dilewati/invalid ditampilkan dalam import summary.

### 3.3 GSC sync
1. Pengguna OAuth memberikan izin read-only.
2. Callback memvalidasi state dan menukar code dengan token.
3. Token terenkripsi disimpan server-side.
4. Sistem memanggil Sites API untuk daftar properti.
5. Pengguna memilih properti.
6. Sync job membuat `gsc_sync_runs`.
7. Query Search Analytics dijalankan per report type dan schema dimensi.
8. Hasil dipaginasi; raw response tidak perlu disimpan penuh kecuali diperlukan untuk debugging aman.
9. Baris di-upsert dengan composite logical key.
10. Sync run diselesaikan dan last sync diperbarui.

## 4. Module boundaries

```text
app/
  Http/Controllers/
  Http/Requests/
  Policies/
  Jobs/
  Models/
  Services/
    Articles/
    Sitemap/
    Seo/Crawler/
    Seo/Parser/
    Seo/Rules/
    Seo/Scoring/
    Google/OAuth/
    Google/SearchConsole/
    Reporting/
```

Controller hanya mengorkestrasi request/response. Jangan letakkan parsing HTML, OAuth, query GSC, atau perhitungan score di Controller.

## 5. Background processing

Gunakan Laravel Queue untuk audit dan sync. Untuk MVP, database queue dapat digunakan. Jalankan queue worker secara terpisah dari web process. Gunakan retry/backoff terbatas, timeout job, dan idempotency key. Scheduler hanya menjadwalkan dispatch job; pekerjaan berat tetap berada di queue.

## 6. Data separation

`audits` tidak boleh di-join atau dihitung sebagai bagian dari nilai GSC. Dashboard boleh menampilkan keduanya berdampingan, tetapi diberi judul dan sumber data yang jelas.

## 7. Architecture diagram

Lihat `diagrams/architecture.mmd`.
