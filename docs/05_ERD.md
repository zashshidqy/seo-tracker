# 05 — Entity Relationship Diagram (ERD)

## 1. Entitas inti

1. `users` — pengguna aplikasi.
2. `articles` — URL artikel WordPress yang dimonitor.
3. `audits` — snapshot setiap audit.
4. `audit_checks` — hasil setiap rule pada satu audit.
5. `seo_issues` — issue yang ditemukan dalam snapshot audit.
6. `seo_issue_histories` — perubahan status issue.
7. `gsc_connections` — koneksi OAuth dan properti GSC.
8. `gsc_sync_runs` — satu eksekusi sinkronisasi.
9. `gsc_performance_rows` — baris hasil Search Analytics beserta dimensi.
10. `activity_logs` — aktivitas penting pengguna.
11. `application_settings` — konfigurasi aplikasi.

Laravel juga memiliki tabel standar seperti `password_reset_tokens`, `sessions`, `jobs`, `job_batches`, dan `failed_jobs` sesuai konfigurasi.

## 2. Relasi

- User 1:N Articles.
- User 1:N Audits.
- Article 1:N Audits.
- Audit 1:N AuditChecks.
- Audit 1:N SeoIssues.
- SeoIssue 1:N SeoIssueHistories.
- User 1:N GscConnections.
- GscConnection 1:N GscSyncRuns.
- GscSyncRun 1:N GscPerformanceRows.
- User 1:N ActivityLogs.

## 3. Prinsip desain data

- Audit bersifat snapshot; audit baru membuat record baru.
- Audit detail dihapus hanya melalui kebijakan retensi eksplisit, bukan ketika artikel diarsipkan.
- Satu artikel dapat memiliki banyak audit.
- Issue yang dihasilkan audit mempunyai sumber audit yang jelas.
- `dimensions` di GSC disimpan sebagai JSON; `dimension_schema` menyimpan urutan nama dimensi dan `dimensions_hash` menghitung identitas row yang stabil.
- GSC row tidak boleh unik hanya berdasarkan page URL karena bisa berbeda tanggal, query, device, country, dan tipe laporan.
- Tabel performa menyimpan rentang query (`start_date`, `end_date`) agar agregasi yang berbeda tidak tercampur.

## 4. Mermaid ERD

Sumber diagram dapat diedit pada `diagrams/erd.mmd`. Diagram awal:

```mermaid
erDiagram
    USERS ||--o{ ARTICLES : creates
    USERS ||--o{ AUDITS : performs
    ARTICLES ||--o{ AUDITS : has
    AUDITS ||--o{ AUDIT_CHECKS : contains
    AUDITS ||--o{ SEO_ISSUES : generates
    SEO_ISSUES ||--o{ SEO_ISSUE_HISTORIES : tracks
    USERS ||--o{ GSC_CONNECTIONS : owns
    GSC_CONNECTIONS ||--o{ GSC_SYNC_RUNS : runs
    GSC_SYNC_RUNS ||--o{ GSC_PERFORMANCE_ROWS : imports
    USERS ||--o{ ACTIVITY_LOGS : performs
```

## 5. Catatan keputusan

- MVP memakai satu properti aktif per koneksi. Jika perlu beberapa properti, buat tabel `gsc_properties` terpisah daripada menambah banyak kolom ke `gsc_connections`.
- Role dapat disimpan sebagai enum/string tervalidasi untuk MVP. Jika permission makin rumit, migrasi ke tabel roles/permissions.
- `application_settings` hanya untuk konfigurasi non-secret. Secret OAuth tetap menggunakan environment/secret manager.
