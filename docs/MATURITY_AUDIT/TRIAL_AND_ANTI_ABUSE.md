# TRIAL LIFECYCLE & IP ANTI-ABUSE ARCHITECTURE — SEO TRACKER

**Tanggal Evaluasi:** 31 Desember 2026  
**Kepatuhan Privasi:** Selaras prinsip minimisasi data, tujuan terbatas, retensi, dan pencabutan persetujuan pada **UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi (UU PDP)**.

## 1. Mekanisme Anti-Trial Abuse Berbasis Risiko (`TrialAbuseService`)
- **Pseudonimisasi IP:** IP dicocokkan menggunakan keyed HMAC-SHA256 (`ip_hmac`) dan hanya menyimpan masked network prefix (`/24` untuk IPv4, `/48` untuk IPv6) dengan batas retensi otomatis **90 hari**.
- **Proteksi Jaringan Bersama (Office/Campus/Carrier NAT):** Sinyal IP tunggal dibatasi maksimal pada tier `review_required` (skor ≤ 55) sehingga **tidak pernah** memblokir permanen pengguna hanya dari satu sinyal IP.
- **Kombinasi Multi-Sinyal:** `ip_burst` + `phone_reused` (HMAC phone hash) + `website_domain_reused` + `disposable_email` + `company_name_duplicate` menghasilkan klasifikasi `normal` (0–29), `review_required` (30–59), `temporary_restricted` (60–84), atau `confirmed_abuse` (85+).
- **Kontrol Master Admin (`/master-admin/abuse-events`):** Review alasan skor, konfirmasi abuse (cooldown), berikan pengecualian (allowlist 90 hari), atau pulihkan akses — seluruh keputusan dicatat di `activity_logs`.

## 2. Lifecycle Trial 7 Hari & Penghapusan Data Aman (`TrialLifecycleService`)
`Trial Active (7d)` → `Trial Ending Reminders (H-3, H-1)` → `Grace Period (7d, read-only + export)` → `Expired / Deletion Scheduled (30d)` → `Safe Purge (lockForUpdate + idempotent)`.
- Upgrade sebelum purge membatalkan `deletion_scheduled_at` dan menjaga 100% data perusahaan.
- Command terjadwal harian: `php artisan app:process-trial-lifecycle` (mendukung `--dry-run`).
