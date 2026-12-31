# PROJECT INVENTORY — SEO TRACKER

**Tanggal Inspeksi:** 31 Desember 2026  
**Repository:** `https://github.com/zashshidqy/seo-tracker.git`  
**Base Commit Audit:** `main` (`d05eb48`) → Branch Overhaul: `feat/saas-maturity-overhaul`  
**Runtime Lokal Terverifikasi:** PHP `8.3.16`, Node.js `v24.21.0`, NPM `12.0.2`, Laravel `13.x`, MySQL `8.4.3`, Vite `7.3.8`

---

## 1. Struktur Aplikasi Utama
- **Eloquent Models:** 57 model (`User`, `Company`, `CompanyMembership`, `CompanyInvitation`, `CompanyVerificationClaim`, `CompanyClaimAuditLog`, `Website`, `Article`, `Audit`, `AuditCheck`, `SeoIssue`, `SeoIssueHistory`, `SeoImprovementLog`, `GscConnection`, `GscSyncRun`, `GscPerformanceRow`, `KeywordInventoryItem`, `KeywordCompetitor`, `KeywordPageAppearance`, `KeywordSerpSnapshot`, `KeywordSerpResult`, `KeywordPageComparison`, `SerpProviderConfig`, `CompetitorDiscoveryRun`, `WebsiteChangeLog`, `SubscriptionPlan`, `Subscription`, `SubscriptionHistory`, `AddOn`, `CompanyAddOn`, `Invoice`, `Payment`, `UsageRecord`, `AiSeoAnalysis`, `AiDailyQuota`, `AiUserQuotaOverride`, `EmailOtp`, `EmailDeliveryLog`, `SupportSession`, `AccountRecoveryRequest`, `WizardDraft`, `BackgroundJobRun`, `ActivityLog`, `ApplicationSetting`, `TrialAbuseEvent`, `IpAbusePolicy`, `CustomerLead`, `SupportTicket`, `SupportTicketMessage`, dll.).
- **Controllers:** 39 HTTP Controllers (terpisah jelas antara Auth/Public, Customer Workspace, Company Admin, dan Master Admin Console).
- **Queue Jobs (8):** `RunSeoAuditJob`, `SyncGscPerformanceJob`, `SyncWordPressPostsJob`, `ImportSitemapJob`, `CheckKeywordRankingJob`, `SyncKeywordMonitorJob`, `DiscoverCompetitorsJob`, `CrawlCompetitorWebsiteJob`.
- **Scheduled & Console Commands (12):** `app:dispatch-gsc-sync`, `app:dispatch-keyword-monitor-sync`, `app:run-weekly-serp-tracking`, `app:monitor-competitor-changes`, `app:process-trial-lifecycle`, `app:backfill-company-tenancy`, `app:backfill-default-website`, `app:backfill-article-titles`, `app:sync-wordpress-posts`, `app:sync-yoast-keywords`, `app:create-user`, `app:readiness-check`.
- **Middleware (9):** `EnsureUserIsActive`, `EnsureUserHasRole`, `EnsureCompanyAdmin`, `EnsureMasterAdmin`, `EnforceSupportSessionReadOnly`, `EnforceMaintenanceMode`, `EnsureFeatureEnabled`, `EnsureRankingBetaEnabled`, `AddSecurityHeaders`.
- **Integrasi Pihak Ketiga:** Google Search Console API (OAuth 2.0 + Service Account RS256 + CSV Fallback), WordPress REST API (Yoast opsional), Serper.dev / SerpApi (multi-provider SERP registry), Free Discovery (DuckDuckGo / SearXNG), Google Gemini API, SMTP/Resend/Brevo Transactional Email, Payment Gateway Adapter (`NullPaymentGateway` siap ekspansi).
