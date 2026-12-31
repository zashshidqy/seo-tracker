# ADR-003: Database-Driven Subscription, 7-Day Trial Default & Safe Data Lifecycle

**Status:** Accepted  
**Tanggal:** 31 Desember 2026  
**Konteks:** Re-engineering Pricing, Trial 7 Hari (Maks. 10 Artikel), dan Lifecycle Data (Phases 6–8)

## Kondisi Sebelumnya
Durasi trial default masih hardcoded `14` hari pada `SubscriptionSettingsService`, `SaasCatalogSeeder`, `OnboardingController`, dan `landing.blade.php`, dengan batas artikel trial `300` serta belum memiliki alur otomatis Grace Period → Deletion Scheduled → Safe Purge.

## Keputusan
1. Menjadikan `SubscriptionSettingsService` + `subscription_plans` sebagai **single source of truth** berbasis database yang dapat diubah langsung dari Master Admin Console (`/master-admin/abuse-events` & `/master-admin/plans`) tanpa menyentuh kode:
   - Default Trial: **7 hari** (configurable 1–90 hari).
   - Default Batas Trial: **1 website**, **maksimal 10 artikel kanonik** (dihitung via `DISTINCT normalized_url_hash` sehingga variasi URL tidak terhitung ganda), 5 kredit AI/bulan, 30 crawl/bulan.
   - Default Grace Period: **7 hari** (read-only + export tetap tersedia).
   - Default Retensi Sebelum Purge: **30 hari** setelah trial/period berakhir.
2. Menyimpan `plan_snapshot` pada setiap `subscriptions` agar perubahan harga/limit plan baru tidak mengubah kontrak subscription existing secara diam-diam.
3. Mengotomatisasi lifecycle melalui `TrialLifecycleService` dan scheduler harian `app:process-trial-lifecycle` dengan `lockForUpdate()`, idempotency, pembatalan otomatis jadwal penghapusan saat upgrade, serta perlindungan mutlak terhadap workspace Internal dan tenant lain.

## Risiko & Mitigasi
- **Race condition upgrade vs scheduled purge:** Dimigasi melalui transaksi DB + `lockForUpdate()` yang memverifikasi ulang status subscription sebelum penghapusan.
- **Backup retention:** Dokumentasi secara transparan menyatakan bahwa salinan backup infrastruktur mengikuti siklus retensi backup tersendiri dan tidak langsung terhapus seketika.
