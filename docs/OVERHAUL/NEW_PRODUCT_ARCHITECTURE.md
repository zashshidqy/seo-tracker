# New Product Architecture — SEO TRACKER

## 1. Dua Bidang Aplikasi yang Terpisah Tegas
1. **Company Workspace (`layouts.app`)** — digunakan oleh pelanggan (Company Owner, Company Admin, Management, SEO Staff, Viewer) untuk mengelola website, menjalankan audit SEO mandiri, menganalisis keyword & performa GSC, serta memantau kompetitor.
2. **Platform Master Admin Console (`layouts.master-admin`)** — digunakan khusus oleh pemilik platform (`is_master_admin = true`) untuk mengelola seluruh perusahaan, katalog paket & add-on, verifikasi sengketa perusahaan, integrasi global (Google OAuth, Email, Free Search Discovery / SERP Adapters), antrean job, dan pengaturan operasional audit.

## 2. Unified SEO Analysis Engine
Satu mesin analisis yang sama melayani **Own Website** (`ownership_type = 'own'`) maupun **Competitor Website** (`ownership_type = 'competitor'`):
- **Transport & Security:** `SafeHttpFetcher` → `DestinationValidator` → `IpSafetyClassifier` → `RobotsPolicyService`.
- **HTML & Sitemap Parsing:** `HtmlDocumentParser` + `SitemapParser` (anti-XXE).
- **Rule & Scoring Engine:** `RuleRegistry` (21 aturan terversi) + `SeoScoringService` + `NativeSeoIntelligenceService` (`native-seo-v2.0`, 5 pilar transparan, independen dari plugin Yoast/Rank Math).
- **On-Demand & Shared Audit Layer:** `OnDemandArticleAuditService` + `AuditOperationalConfigService` + `RunSeoAuditJob` (`ShouldBeUnique`).
- **Change & Improvement Tracking:** `WebsiteChangeLog` (diff HTML mingguan gratis) + `SeoImprovementLog` (workflow Before & After + `Validate Fix`).

## 3. Search & Competitor Discovery Pipeline (100% Free Strategy)
- **Seed Extraction:** Otomatis dari query Google Search Console website sendiri + topik konten halaman teraudit (`Title`, `H1`, `H2`).
- **Free Discovery Providers:** `FreeSearchDiscoveryManager` mencoba `SearxngDiscoveryProvider` (self-hosted) → `DuckDuckGoDiscoveryProvider` (public instant API) → observasi publik tersimpan, tanpa paid SERP API dan tanpa Google Search scraping.
- **Competitor Scoring:** Klasifikasi berbasis jumlah keyword overlap (`Strong Competitor` ≥ 3, `Relevant Competitor` = 2, `Possible Competitor` = 1) dan auto-crawl halaman publik di background.
