# PRICING & SUBSCRIPTION ASSESSMENT — SEO TRACKER

**Tanggal Evaluasi:** 31 Desember 2026

## 1. Arsitektur Pricing Database-Driven
- **Plans & Add-ons:** Dikelola penuh oleh Master Admin pada `/master-admin/plans` (`subscription_plans`, `add_ons`, `company_add_ons`) — harga, mata uang, billing cycle, batas website, user, artikel, crawl, kredit AI, retensi histori, dan feature flags tidak lagi hardcoded di controller.
- **Trial Lifecycle Config:** Dikelola terpusat melalui `SubscriptionSettingsService` dan UI `/master-admin/abuse-events`:
  - Default Trial: **7 hari** (configurable 1–90 hari)
  - Maksimal Website Trial: **1**
  - Maksimal Artikel Trial: **10 artikel kanonik** (dihitung dari `DISTINCT normalized_url_hash`)
  - Grace Period: **7 hari** (ekspor data tetap diizinkan)
  - Retensi Sebelum Purge: **30 hari**
- **Contract Versioning:** Setiap `subscriptions` menyimpan `plan_snapshot` sehingga perubahan harga/limit plan baru tidak secara sepihak mengubah kontrak pelanggan existing.
- **Pemisahan Role vs Entitlement:** Role (`CompanyAdmin`, `Management`, `SeoStaff`, `Viewer`) mengontrol izin aksi, sedangkan `CompanyEntitlementService` mengontrol batas kuota & fitur di backend.
- **Payment Architecture:** Modular via `PaymentGatewayInterface` (`NullPaymentGateway` aktif + pencatatan invoice/pembayaran manual terverifikasi di Master Admin; **nol transaksi palsu**).
