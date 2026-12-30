# Technical Architecture Audit — SEO TRACKER (Phase 0)

## 1. Stack Aktual
- **Backend:** PHP 8.4 / Laravel 12, Eloquent ORM, Database Queue (`jobs`, `failed_jobs`), Laravel Scheduler (`routes/console.php`).
- **Database:** MariaDB (produksi & pengembangan lokal) + SQLite in-memory untuk 279+ automated tests.
- **Frontend:** Blade reusable components (`resources/views/components/nb/`), Bootstrap 5 grid/utilities, vanilla ES modules (`resources/js/app.js`, `wizard.js`, `article-search.js`), Chart.js, Vite 7 (`npm run build`).

## 2. Audit Modul & Perbaikan Arsitektur
| Area | Temuan Awal | Solusi Arsitektur Baru |
|---|---|---|
| **Multi-Tenancy** | Data lama pra-SaaS belum semuanya terikat `company_id` dan `website_id`. | `TenantContextService` + `WebsiteAccessService` menegakkan isolasi `company_id` & pemisahan `ownership_type` (`own` vs `competitor`) secara additive tanpa menghapus data lama. |
| **Admin Separation** | Role `admin` internal dan pemilik platform perlu batas tegas. | Flag `users.is_master_admin` + middleware `EnsureMasterAdmin` (`master-admin`) memisahkan kontrol platform dari `CompanyRole::CompanyAdmin` (`company-admin`). |
| **SEO Crawler** | Hanya mengizinkan domain own website di `allowed_hosts`. | `DomainAllowlistService` membaca seluruh `websites` aktif milik workspace (own & competitor) dan tetap melewati `DestinationValidator` + `IpSafetyClassifier` + `RobotsPolicyService` (anti-SSRF). |
| **Article Audit Queue** | `RunSeoAuditJob` belum `ShouldBeUnique`, berisiko membuat audit ganda saat dibuka bersamaan. | `OnDemandArticleAuditService` dengan `Cache::lock`, `dedup_key` SHA-256 per tenant/website/URL/versi, `RunSeoAuditJob implements ShouldBeUnique`, serta batas concurrency global & per-workspace. |
| **SERP & Discovery** | Terikat satu konfigurasi provider. | Dipisahkan menjadi `FreeSearchDiscoveryManager` (`SearxngDiscoveryProvider`, `DuckDuckGoDiscoveryProvider`) yang 100% gratis untuk discovery, serta `SerpProviderRegistry` modular dengan kredensial terenkripsi & status jujur. |
