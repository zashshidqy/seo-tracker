# SEO TRACKER — Complete Project Summary & Technical Handover

**Audit Type:** Strictly Read-Only Technical, Architectural, Security, Product, UX & Operational Audit  
**Audit Date:** 31 Desember 2026  
**Workspace Audited:** `c:\laragon\www\seo-monitoring`  
**Active Branch Audited:** `feat/saas-maturity-overhaul` (HEAD `a90b35b`, 6 commits ahead of `origin/main` `d05eb48`)  
**Scope Rule:** Zero source code changes, zero database mutations, zero package installs, zero paid API calls, zero secret/PII disclosure.

---

## Evidence Classification Legend

Every technical statement in this document is classified using one of five strict evidence tags:

| Tag | Meaning |
|---|---|
| **`Verified`** | Confirmed directly from repository source code, database schema/metadata, configuration files, or executed read-only tests/audits. |
| **`Observed`** | Directly seen during runtime execution, database metadata queries, or prior browser verification artifacts. |
| **`Claimed`** | Stated in earlier project documentation, commit messages, or ADRs, without full runtime/production verification in this audit. |
| **`Inferred`** | Technical deduction drawn from code structure and configuration, not directly runtime-tested against live external infrastructure. |
| **`Unknown`** | Cannot be verified from local repository/environment (e.g., live production server state, hosting cron execution, live billing/DNS/SSL runtime). |

---

## 1. Executive Summary

- **Kondisi Umum (`Verified`):** SEO TRACKER adalah aplikasi **Laravel 13 Modular Monolith** (PHP 8.3.16, MySQL 8.4.3, Blade + Bootstrap 5.3 + Custom Neobrutalism CSS + Vite 7) yang berevolusi secara cepat dari aplikasi monitoring SEO internal satu perusahaan menjadi platform SaaS multi-tenant dengan **262 route**, **44 controller**, **57 model**, **152 service class**, **66 tabel database** (42 migration), **119 view Blade**, dan **70 file test** (`285 passed`, `3,693 assertions` pada SQLite in-memory; `vendor/bin/pint --test` lulus).
- **Akar Masalah "Pengembangan Tidak Terarah" (`Verified`):** Evolusi berlapis dari sistem internal -> internship scope -> multi-website -> commercial SaaS overhaul meninggalkan **banyak modul tumpang tindih** yang masih hidup bersamaan di codebase:
  1. **Dua sistem Subscription/Admin paralel:** Legacy `AdminSubscriptionController` (`/admin/subscriptions`, `SubscriptionEntitlementService`) dan sistem multi-tenant baru `MasterAdminController` (`/master-admin/plans`, `CompanyEntitlementService`).
  2. **Empat modul Keyword/Ranking paralel:** `KeywordInventory` (`/keyword-inventory`), `RankingMonitor` Beta (`/ranking-monitor`), serta dua modul feature-flagged legacy `KeywordMonitor` (`/keywords`) dan `ArticlePerformance` (`/article-performance`).
  3. **Tiga alur koneksi Google Search Console (GSC):** Legacy `/google/connection`, Website Setup 4-langkah (`/websites/{website}`), dan One-Click OAuth Wizard (`/websites/{website}/google/wizard`).
  4. **Pemisahan otorisasi yang belum bersih:** Rute legacy `role:admin` (`/users`, `/admin/data-management`, `/admin/subscriptions`, `/operations`, `/settings`) masih dapat diakses oleh akun ber-`role=admin` non-Master Admin dengan query lintas seluruh database, dan `hasPlatformCapability()` hanya ditegakkan di `MasterAdminOperationsController` (belum di `MasterAdminController` yang menangani 75 rute utama).
- **Temuan Paling Kritis (`Verified`):**
  1. **Security / Dependencies:** `composer audit` menemukan **47 security advisories pada 13 package PHP** (termasuk `laravel/framework 13.45.0`, `symfony/http-foundation`, `masterminds/html5`, `guzzlehttp/guzzle`, `egulias/email-validator`).
  2. **Security / Multi-Tenant & RBAC:** Legacy route group `role:admin` beroperasi secara global tanpa isolasi `company_id`, `MasterAdminController` tidak memeriksa granular `platform_role` (`hasPlatformCapability`), dan `RegisteredUserController::store()` memakai flag client-supplied `phone_field_present` yang memungkinkan bypass validasi nomor telepon wajib via direct POST.
  3. **SERP & Keyword Inventory:** Di database lokal, `serp_provider_configs = 0` baris, `keyword_serp_snapshots = 0` baris, dan `keyword_page_appearances = 0` baris meskipun `keyword_inventory_items = 208` dan `gsc_performance_rows = 626`. Penyebab struktural utama: GSC sync berjalan terpisah (`["query"]` dan `["page"]`, tidak pernah `["query","page"]`), sehingga pemetaan Own Pages dari GSC selalu kosong; selain itu UI `keyword-inventory/show.blade.php` tidak menampilkan filter marketplace/directory/social/news/sponsored maupun label `domain_group` meskipun backend sudah menyediakannya.
  4. **Commercial Readiness:** Payment gateway hanya `NullPaymentGateway` (manual invoice/payment saja), semua paket berbayar (`starter`, `growth`, `business`, `enterprise`) dan 8 add-on berstatus `draft` dengan `price_amount = 0`, serta terdapat ketidakkonsistenan antara default kode `trialMaxArticles = 10` vs data tabel `subscription_plans` (`free_trial.max_articles = 300`, `duration_days = 14`).

---

## 2. Project Identity

| Attribute | Value | Evidence |
|---|---|---|
| **Project Name** | SEO TRACKER (`config('app.name')`) | `Verified` — `.env`, `config/app.php` |
| **Repository URL** | `https://github.com/zashshidqy/seo-tracker.git` | `Verified` — `git remote -v` |
| **Local Workspace** | `C:\laragon\www\seo-monitoring` | `Verified` — `git rev-parse --show-toplevel` |
| **Target Production URL** | `https://seo.securesystem.id` | `Claimed` — `docs/DEPLOYMENT_SEO_SECURESYSTEM.md` (live production runtime = `Unknown`) |
| **Staging Environment** | None configured in repository | `Unknown` |
| **Primary Framework** | Laravel `13.45.0` (`^13.0`) on PHP `8.3.16` | `Verified` — `composer show --direct`, `php -v` |
| **Existing Documentation** | 75 files inside `docs/` (`00`–`20`, `OVERHAUL/`, `MATURITY_AUDIT/`, `ARCHITECTURE/ADR/`, `diagrams/`, `DEPLOYMENT_SEO_SECURESYSTEM.md`, `SETUP_WINDOWS_LARAGON.md`, `SETUP_FEDORA.md`) | `Verified` — filesystem audit |
| **Excluded Local Folder** | `laporan/` (internship report artifacts, excluded from git) | `Verified` — repository state |

### Environment Distinction

| Environment | Status | Evidence |
|---|---|---|
| **Local Development (Windows + Laragon)** | Active, PHP 8.3.16, Node v24.21.0, MySQL `seo_tracker` (66 tables, 42 migrations ran) | `Verified` |
| **Staging** | Not defined | `Unknown` |
| **Production (`seo.securesystem.id`)** | Deployment documentation exists (`docs/DEPLOYMENT_SEO_SECURESYSTEM.md`), targeting cPanel/DomaiNesia shared hosting (`~/apps/seo-tracker`) or VPS. Actual live server commit, `.env`, cron, queue worker, SSL, and DB state were **not** probed. | `Unknown` (docs: `Claimed`) |

---

## 3. Git and Repository Status

All checks executed strictly read-only (`git status`, `git branch -vv`, `git log -10`, `git rev-list`, `git stash list`):

| Check | Actual Value | Status |
|---|---|---|
| **Active Branch** | `feat/saas-maturity-overhaul` | `Verified` |
| **HEAD Commit** | `a90b35b` — `docs(audit): publish Grand SaaS Maturity Audit reports and ADRs` | `Verified` |
| **Remote `origin/main` Commit** | `d05eb48` — `feat(overhaul): add Master Admin Free Discovery config, 6-preset Reports, WCAG AA contrast test & complete Grand Overhaul documentation` | `Verified` |
| **Branch Divergence (`origin/main...HEAD`)** | **0 behind, 6 commits ahead** (local branch `feat/saas-maturity-overhaul` has **not** been pushed to GitHub or merged into `main`) | `Verified` |
| **Modified / Staged Files** | `0` modified, `0` staged (working tree clean before creating this handover file) | `Verified` |
| **Untracked Files** | `public/build.zip` (manual cPanel asset transfer artifact, untracked) | `Verified` |
| **Git Stash** | `stash@{0}: On feat/simple-gsc-website-connection: backup-local-whitespace-before-sync` | `Verified` |
| **Local Branches Count** | 19 local branches (many historical phase branches still retained: `feat/ui-shell`, `feat/seo-crawler`, `feat/gsc-dashboard`, `refactor/internship-report-scope`, etc.) | `Verified` |
| **Merge Conflicts** | None | `Verified` |

### 6 Unpushed Commits on `feat/saas-maturity-overhaul` (`Verified`)

1. `5a2583d` — `feat(security): add IP HMAC trial abuse risk scoring, E.164 phone registration, consent and leads`
2. `94633a9` — `feat(trial): implement configurable 7-day trial, 10-article limit, auto lifecycle and sidebar countdown`
3. `8166620` — `feat(serp): improve canonical own-page matching, marketplace filter and 12-section landing page`
4. `7f182aa` — `feat(support): add Support Ticketing, Master Admin operational consoles and checkbox contrast`
5. `4353413` — `test(overhaul): add SaaS maturity overhaul regression test suite`
6. `a90b35b` — `docs(audit): publish Grand SaaS Maturity Audit reports and ADRs`

### Repository Directory Layout (`Verified`)

| Folder | Item Count | Role |
|---|---|---|
| `app/Http/Controllers` | 44 PHP files | Web & JSON endpoint controllers |
| `app/Models` | 57 PHP files | Eloquent ORM models |
| `app/Services` | 152 PHP files | Domain business logic & external integrations |
| `app/Jobs` | 8 PHP files | Asynchronous queue jobs |
| `app/Console/Commands` | 12 PHP files | Artisan operational & scheduled commands |
| `app/Http/Middleware` | 9 PHP files | Security headers, maintenance, RBAC, support read-only, feature flags |
| `app/Policies` | 9 PHP files | Resource-level authorization policies |
| `app/Enums` | 32 PHP files | Backed enums for domain states |
| `app/Http/Requests` | 21 PHP files | FormRequest validation classes |
| `database/migrations` | 42 PHP files | Schema definitions (all 42 ran locally) |
| `database/seeders` | 4 PHP files | Catalog, settings, and demo/admin seeders |
| `resources/views` | 119 Blade files | Server-rendered UI templates & components |
| `resources/css`, `resources/js` | Custom CSS + vanilla JS | Neobrutalism design system & interactive scripts |
| `tests/Feature`, `tests/Unit` | 57 Feature + 13 Unit (70 files) | PHPUnit automated test suite |
| `docs/` | 75 files | Specs, diagrams, ADRs, audit reports, deployment guides |

---

## 4. Tech Stack

### 4.1 Frontend Packages (`Verified` — `package.json`, `vite.config.js`)

| Package | Version (`package.json`) | Purpose | Status | Risk |
|---|---|---|---|---|
| **Laravel Blade** | Bundled w/ Laravel `13.45.0` | Server-side HTML templating | Active | Low |
| `bootstrap` | `^5.3.3` | Responsive grid, modals, tables, dropdowns | Active | Low |
| `@popperjs/core` | `^2.11.8` | Bootstrap dropdown/popover positioning | Active | Low |
| `bootstrap-icons` | `^1.11.3` | UI iconography | Active | Low |
| `@fontsource/plus-jakarta-sans` | `^5.2.5` | Self-hosted primary typography | Active | Low |
| `chart.js` | `^4.6.3` | Dashboard & GSC trend visualizations | Active | Low |
| `axios` | `^1.11.0` | AJAX/HTTP helper (devDependency) | Active | Low |
| `vite` | `^7.0.7` (build `7.3.8`) | Asset bundler (`resources/css/app.css`, `resources/js/app.js`) | Active | Low |
| `laravel-vite-plugin` | `^2.0.0` | Laravel Vite integration | Active | Low |
| `concurrently` | `^9.0.1` | Local `composer dev` multi-process runner | Dev only | Low |

- **Not Used (`Verified`):** No React, Vue, Svelte, Inertia, Livewire, Tailwind CSS, TypeScript, Pinia/Redux, Jest, Vitest, Cypress, or Playwright config in repository.
- **NPM Security Audit (`Verified`):** `npm audit --omit=dev` -> **`found 0 vulnerabilities`**.

### 4.2 Backend Packages (`Verified` — `composer.json`, `composer show --direct`, `composer audit`)

| Package | Installed Version | Purpose | Status | Risk |
|---|---|---|---|---|
| `php` | `8.3.16` (req `^8.3`) | Runtime | Active | Low |
| `laravel/framework` | `13.45.0` | Core web/queue/ORM/auth framework | Active | **High — 6 advisories in `composer audit`** |
| `barryvdh/laravel-dompdf` | `3.1.2` | PDF report export (`isRemoteEnabled=false`) | Active | Low |
| `phpoffice/phpspreadsheet` | `5.12.0` | `.xlsx` report export (formula-sanitized) | Active | Low |
| `laravel/tinker` | `3.2.0` | CLI REPL | Active | Low |
| `phpunit/phpunit` | `12.5.47` | Unit & Feature test runner | Dev | Low |
| `laravel/pint` | `1.32.3` | Code style linter | Dev | Low |
| `mockery/mockery` | `1.6.15` | Test mocking | Dev | Low |
| `fakerphp/faker` | `1.24.1` | Test factories | Dev | Low |
| `laravel/pail` | `1.3.0` | Local log viewer | Dev | Low |
| `nunomaduro/collision` | `8.9.6` | CLI exception formatting | Dev | Low |

- **Composer Security Audit (`Verified` — `composer audit --no-interaction`):** **47 security advisories affecting 13 packages** in `composer.lock`:
  - `laravel/framework` (6), `symfony/http-foundation` (8), `masterminds/html5` (8), `symfony/mime` (5), `symfony/routing` (3), `egulias/email-validator` (2), `league/commonmark` (2), `nesbot/carbon` (2), `symfony/mailer` (2), `guzzlehttp/guzzle` (1), `nette/utils` (1), `symfony/error-handler` (1), `symfony/http-kernel` (multiple).

### 4.3 External Integrations (`Verified` / `Observed`)

| Provider | Function | Configuration Status (Local `.env` / DB) | Cost Model | Dependency |
|---|---|---|---|---|
| **Google OAuth 2.0 + GSC API v3** | OAuth login, property list, Search Analytics sync | `GOOGLE_CLIENT_ID/SECRET/REDIRECT_URI = [SET]`; `gsc_connections = 4` (`Verified`) | Free (Google API quota) | Laravel HTTP Client / Guzzle (no `google/apiclient`) |
| **Google Service Account** | Headless GSC sync without OAuth popup | Supported in code (`GoogleServiceAccountService`), DB key status `Unknown` | Free | OpenSSL JWT signing |
| **WordPress REST API + Yoast** | Post sync, title resolution, `_yoast_wpseo_focuskw` | `WP_REST_USERNAME/APP_PASSWORD/YOAST_FOCUS_FIELD = [SET]` (`Verified`) | Free | Laravel HTTP Client |
| **Google Gemini API** | AI SEO Assistant & comparison insights | `GEMINI_API_KEY = [SET]`; `ai_gemini_model = gemini-2.5-flash` (`Verified`) | Paid / Free tier per key | `GeminiClient` HTTP |
| **Serper.dev / SerpAPI** | Organic Google SERP snapshots | **`serp_provider_configs = 0` rows in local DB** (`Verified` — not configured locally; production = `Unknown`) | Paid per request | `SerperSerpProvider`, `SerpApiSerpProvider` |
| **SearXNG / DuckDuckGo** | Free autonomous competitor discovery | `discovery_searxng_base_url = https://searx.securesystem.id`, `discovery_duckduckgo_enabled = 1` (`Verified`) | Free (self-hosted / public) | `FreeSearchDiscoveryManager` |
| **SMTP / Resend / Brevo** | OTP emails, welcome, trial lifecycle reminders | `MAIL_MAILER`, `MAIL_HOST` set in `.env`; runtime delivery in prod = `Unknown` | Free/Paid | `TransactionalEmailService` |
| **Payment Gateway** | Commercial checkout & webhooks | **`NullPaymentGateway` bound in `AppServiceProvider`** (`Verified` — Not Implemented) | N/A | `PaymentGatewayInterface` |

---

## 5. Application Architecture

### 5.1 System Architecture Map (`Verified`)

```mermaid
flowchart TB
    subgraph Client["Browser / Client Layer"]
        PUB["Public Landing, Auth & OTP Pages"]
        WS["Customer Workspace UI\n(layouts/app.blade.php + Bootstrap 5 + Neobrutalism CSS + Chart.js)"]
        MA["Master Admin Console UI\n(layouts/master-admin.blade.php)"]
    end

    subgraph HTTP["Laravel 13 Web Layer (routes/web.php — 262 routes)"]
        MW["Global & Route Middleware\nAddSecurityHeaders, EnforceMaintenanceMode,\nEnforceSupportSessionReadOnly, auth, active,\ncompany-admin, master-admin, role, feature"]
        CTRL["44 Controllers\n(e.g. MasterAdminController 1302L,\nWebsiteConnectionController 754L,\nKeywordInventoryController 649L)"]
        POL["9 Policies + 5 Gates\n+ WebsiteAccessService\n+ TenantContextService"]
    end

    subgraph Domain["Domain Services (152 Services)"]
        SEO["SEO Audit Engine\nSafeHttpFetcher -> HtmlDocumentParser\n-> RuleRegistry -> SeoScoringService\n+ OnDemandArticleAuditService (Cache::lock)"]
        GSC["GSC & WordPress\nGoogleOAuthService, GoogleServiceAccountService,\nGscSyncService, WordPressPostSyncService,\nYoastFocusKeyphraseResolver"]
        KW["Search & Competitor Intelligence\nKeywordInventoryService, SerpSnapshotService,\nSerpRequestService, AutonomousCompetitorDiscoveryService,\nUnifiedCompetitorAnalysisService"]
        AI["AI Assistant\nGeminiSeoAssistantService, AiQuotaService"]
        BILL["SaaS & Anti-Abuse\nCompanyEntitlementService, TrialLifecycleService,\nTrialAbuseService, EmailOtpService,\nNullPaymentGateway"]
        LEGACY["Legacy / Parallel Modules\nSubscriptionEntitlementService,\nKeywordMonitor*, ArticlePerformance*,\nRankingMonitorService (Beta)"]
    end

    subgraph Async["Async Runtime"]
        Q["Laravel Queue (database driver)\n8 Jobs: RunSeoAuditJob, SyncGscPerformanceJob,\nImportSitemapJob, SyncWordPressPostsJob,\nCrawlCompetitorWebsiteJob, DiscoverCompetitorsJob,\nCheckKeywordRankingJob, SyncKeywordMonitorJob"]
        SCH["Laravel Scheduler (routes/console.php)\n5 Scheduled Commands"]
    end

    subgraph Data["Persistence & External APIs"]
        DB[("MySQL 8.4.3\n66 Tables / 42 Migrations\n+ Cache/Sessions/Jobs Tables")]
        EXT["External APIs\nGoogle OAuth/GSC, WordPress REST,\nGemini API, Serper/SerpAPI,\nSearXNG/DDG, SMTP/Resend/Brevo"]
    end

    PUB & WS & MA --> MW --> CTRL --> POL
    CTRL --> SEO & GSC & KW & AI & BILL & LEGACY
    CTRL --> Q
    SCH --> Q
    Q --> SEO & GSC & KW
    SEO & GSC & KW & AI & BILL & LEGACY --> DB
    SEO & GSC & KW & AI & BILL --> EXT
```

### 5.2 Architectural Strengths & Weaknesses (`Verified`)

- **Cleanly Separated Modules:**
  - `app/Services/Seo/Crawler/*` (SSRF-safe HTTP fetcher, DNS pinning, IP classifier, robots policy).
  - `app/Services/Serp/*` (adapter registry, credential manager, single choke point `SerpRequestService`, normalizer, domain classifier).
  - `app/Services/Subscriptions/TrialLifecycleService.php` & `app/Services/Security/TrialAbuseService.php` (transactional locks, HMAC privacy).
  - `app/Services/Reports/*` (PDF/Excel export with OWASP formula sanitization).
- **Mixed / Overlapping Modules & Duplicated Logic:**
  - `MasterAdminController.php` (**1,302 lines**), `WebsiteConnectionController.php` (**754 lines**), `KeywordInventoryController.php` (**649 lines**), and `CompetitorIntelligenceController.php` (**548 lines**) hold substantial query, orchestration, and validation logic directly in controllers.
  - **Duplicate Entitlement Services:** `SubscriptionEntitlementService` (user-scoped, legacy `/admin/subscriptions`) coexists with `CompanyEntitlementService` (company-scoped, SaaS `/master-admin/*` & `/company/*`).
  - **Duplicate Keyword/Rank Engines:** `KeywordInventoryService` + `SerpSnapshotService` coexist with `RankingMonitorService` (`managed_keywords`, `serp_rank_snapshots`), `KeywordMonitorQueryService` (`keyword_daily_metrics`), and `ArticlePerformanceQueryService` (`keyword_page_metrics`).
  - **Duplicate Provider Stubs:** `AppServiceProvider` still binds `CompetitorProviderInterface -> UnconfiguredCompetitorProvider` and `RankingProviderInterface -> UnconfiguredRankingProvider` even though `SerpProviderManager` and `FreeSearchDiscoveryManager` were built afterward.
- **Bottlenecks & Single Points of Failure (`Inferred` / `Verified`):**
  - Database-backed `QUEUE_CONNECTION`, `CACHE_STORE`, and `SESSION_DRIVER` share a single MySQL instance; heavy crawls + cache locks + polling can contend on DB locks under multi-tenant growth.
  - `OnboardingController::index()` and `selectPlan()` invoke `app(SaasCatalogSeeder::class)->run()` on live HTTP requests (`OnboardingController.php:38,131`).
  - `AppServiceProvider` runs 4 View Composers executing tenant, website, GSC status, maintenance, and subscription queries on almost every rendered view (`AppServiceProvider.php:105-190`).

---

## 6. Frontend Architecture

- **Rendering Paradigm (`Verified`):** 100% Server-Side Rendered (SSR) Laravel Blade (`119` `.blade.php` files) enhanced with vanilla JavaScript (`resources/js/app.js`, `resources/js/article-search.js`) and Bootstrap 5 JS components.
- **Layouts (`Verified`):**
  - `resources/views/layouts/app.blade.php` — Customer Workspace shell (`partials/sidebar.blade.php`, `partials/topbar.blade.php`, `partials/mobile-nav.blade.php`, `partials/alerts.blade.php`).
  - `resources/views/layouts/master-admin.blade.php` — Dedicated Master Admin Control Plane shell with its own desktop sidebar and mobile bottom navigation.
  - `resources/views/landing.blade.php` & `resources/views/auth/*` — Public landing, legal, login, registration, OTP, and password reset views.
- **Shared Blade Components (`Verified`):** Reusable `<x-nb.*>` components under `resources/views/components/nb/` (brand-logo, card, metric-card, badge, table, alert, state, action-menu, etc.).
- **Styling (`Verified`):** `resources/css/app.css` imports Bootstrap 5, Bootstrap Icons, `@fontsource/plus-jakarta-sans`, and `resources/css/neobrutalism.css`. Compiled via Vite into `public/build/`.
- **State & Forms (`Verified`):** Standard Laravel HTML forms with `@csrf`, `@method`, `data-submit-lock`, server-side session flash alerts (`status`/`error`), and `WizardDraftController` JSON endpoints (`/wizard-drafts/{wizardKey}`) for draft persistence.
- **AJAX / JSON Endpoints (`Verified`):** `/articles/search`, `/keyword-inventory/search`, `/jobs/status`, `/audits/{audit}/status`, `/google/sync-runs/{syncRun}/status`, `/wizard-drafts/{wizardKey}`.
- **Frontend Automated Testing (`Verified`):** None configured (`package.json` has no JS test runner; UI tests are HTTP/HTML assertions inside Laravel PHPUnit Feature tests).

---

## 7. Backend Architecture

- **Framework & Entry (`Verified`):** Laravel 13 slim bootstrap (`bootstrap/app.php`) registering web routes (`routes/web.php`), console routes (`routes/console.php`), health route (`/up`), custom middleware aliases (`active`, `company-admin`, `feature`, `master-admin`, `ranking-beta`, `role`), and global web middleware (`AddSecurityHeaders`, `EnforceMaintenanceMode`, `EnforceSupportSessionReadOnly`).
- **API vs Web (`Verified`):** No `routes/api.php` or Sanctum/Passport token auth; all 262 routes are session-authenticated web routes (with a small subset returning JSON for polling/search).
- **Controller Fatness Assessment (`Verified`):** Business logic separation is **mixed**:
  - Domain engines (Crawler, SEO Rules, SERP adapters, GSC client, Trial lifecycle, Abuse scoring) are well-encapsulated in `app/Services/*`.
  - However, the top 4 controllers remain overly fat: `MasterAdminController` (`1,302` lines), `WebsiteConnectionController` (`754` lines), `KeywordInventoryController` (`649` lines), and `CompetitorIntelligenceController` (`548` lines).
- **Background Jobs & Scheduler (`Verified`):** 8 Queue Jobs under `app/Jobs/` + 5 scheduled Artisan commands in `routes/console.php` (`withoutOverlapping()`, `Asia/Jakarta` timezone).
- **Error Handling & Logging (`Verified`):** Standard Laravel exception handling + structured `ActivityLogger` (`activity_logs` table with `company_id` and `is_platform_event` flags).

---

## 8. Database Architecture

- **Engine & Local State (`Verified`):** MySQL `8.4.3` (`seo_tracker`), **66 tables**, **42 migrations** (all 42 ran across batches 1–7).
- **Key Domain Table Groups (`Verified`):**
  - **Tenancy & Identity:** `companies`, `company_memberships`, `company_invitations`, `company_verification_claims`, `company_claim_audit_logs`, `users`, `email_otps`, `email_delivery_logs`, `account_recovery_requests`, `support_sessions`, `password_reset_tokens`, `sessions`.
  - **Websites & Content:** `websites`, `website_user`, `articles`, `website_change_logs`.
  - **SEO Audit & Issues:** `audits`, `audit_checks`, `seo_issues`, `seo_issue_histories`, `seo_improvement_logs`.
  - **GSC:** `gsc_connections`, `gsc_sync_runs`, `gsc_performance_rows`.
  - **Keyword Inventory & SERP (New):** `keyword_inventory_items`, `keyword_page_appearances`, `keyword_serp_snapshots`, `keyword_serp_results`, `keyword_competitors`, `keyword_page_comparisons`, `serp_provider_configs`, `competitor_discovery_runs`.
  - **Keyword Monitor & Ranking (Legacy/Beta Parallel Tables):** `keyword_daily_metrics`, `keyword_page_metrics`, `keyword_sync_histories`, `keyword_tracking_configurations`, `managed_keywords`, `manual_serp_result_urls`, `serp_rank_snapshots`, `serp_sync_histories`.
  - **AI:** `ai_seo_analyses`, `ai_daily_quotas`, `ai_user_quota_overrides`.
  - **SaaS Billing, CRM & Support:** `subscription_plans`, `subscriptions`, `subscription_histories`, `add_ons`, `company_add_ons`, `invoices`, `payments`, `usage_records`, `customer_leads`, `support_tickets`, `support_ticket_messages`, `trial_abuse_events`, `ip_abuse_policies`.
  - **Platform & Queue:** `application_settings`, `activity_logs`, `background_job_runs`, `wizard_drafts`, `jobs`, `job_batches`, `failed_jobs`, `cache`, `cache_locks`, `migrations`.
- **Schema Consistency & Duplication Findings (`Verified`):**
  - **Table Duplication:** Three parallel keyword/SERP table families exist simultaneously (`keyword_inventory_*` + `keyword_serp_*`, `keyword_daily_metrics`/`keyword_page_metrics`, and `managed_keywords`/`serp_rank_snapshots`).
  - **Tenant Ownership Evolution:** `company_id` was added retroactively in migration `2026_12_30_000100`; older rows in `gsc_sync_runs` (e.g., runs #6–#13) still have `website_id = NULL`.
  - **Unique Key Safety:** `articles.normalized_url_hash CHAR(64)` and `keyword_page_appearances.normalized_url_hash` properly avoid MySQL InnoDB 3072-byte index limits.
- **Local Non-PII Row Counts (`Observed`):** `companies: 1`, `users: 3`, `websites: 1`, `articles: 55`, `audits: 26`, `seo_issues: 10`, `keyword_inventory_items: 208`, `keyword_page_appearances: 0`, `keyword_serp_snapshots: 0`, `serp_provider_configs: 0`, `gsc_connections: 4`, `gsc_performance_rows: 626`, `subscription_plans: 6`, `add_ons: 8`, `subscriptions: 1` (internal), `support_tickets: 0`, `jobs: 0`, `failed_jobs: 0`.

---

## 9. Complete Menu Inventory

All entries extracted directly from `routes/web.php`, `resources/views/partials/sidebar.blade.php`, `resources/views/partials/mobile-nav.blade.php`, and `resources/views/layouts/master-admin.blade.php` (`Verified`).

### 9.1 Public / Landing & Auth Routes

| Menu | Route | Purpose | UI Components | Backend Endpoint | Database | Permission | Primary Action | Data Source | Status |
|---|---|---|---|---|---|---|---|---|---|
| Landing Page | `GET /` (`home`) | Public 12-section product showcase & active plan display | Hero, feature grid, pricing cards, CTA (`landing.blade.php`) | Closure in `routes/web.php` | `subscription_plans`, `application_settings` | Public (auth redirects to dashboard/master-admin) | Start Free Trial / Sign In | DB active plans + trial settings | `Verified` — Working |
| Terms & Privacy | `GET /terms`, `GET /privacy` | Legal & privacy disclosure | Static legal pages | `LegalController@terms`, `privacy` | None | Public | Read legal terms | Static Blade | `Verified` — Working |
| Login | `GET/POST /login` | Session authentication | Login form + brand logo | `AuthenticatedSessionController` | `users`, `sessions` | Guest (`throttle:15,1`) | Sign in | MySQL `users` | `Verified` — Working |
| Register | `GET/POST /register` | Self-serve commercial signup | Name, company, email, E.164 phone, password, consent | `RegisteredUserController@create,store` | `users`, `customer_leads`, `trial_abuse_events`, `email_otps` | Guest (`throttle:10,1`) | Create account & send OTP | DB + Mail provider | `Verified` — Partially Working (phone bypass bug on direct POST; requires SMTP) |
| Email OTP Verification | `GET/POST /verify-email-otp` | Verify 6-digit email OTP | OTP form + resend countdown | `RegisteredUserController@showVerification,verify,resend` | `email_otps`, `email_delivery_logs`, `users` | Authenticated | Verify email | DB + Mail provider | `Verified` — Requires External Mail Config for live Gmail |
| Forgot / Reset Password (OTP) | `GET/POST /forgot-password*` | 3-step email OTP password recovery | Request, verify OTP, set new password | `PasswordOtpResetController` | `email_otps`, `users` | Guest (`throttle:otp-*`) | Reset password | DB + Mail provider | `Verified` — Requires External Mail Config |
| Team Invitation | `GET/POST /invitations/{token}` | Accept company team invite | Invitation accept form | `CompanyInvitationController` | `company_invitations`, `company_memberships` | Public/Guest (`throttle:10,1`) | Join company | DB | `Verified` — Working |
| Onboarding Wizard | `GET /onboarding`, `POST /onboarding/*` | 4-step company, trial plan, first website setup | Stepper wizard (`onboarding/index.blade.php`) | `OnboardingController` | `companies`, `subscriptions`, `websites`, `customer_leads` | Auth + Verified Email | Create workspace & start trial | DB (`SaasCatalogSeeder` called inline!) | `Verified` — Working (with inline seeder tech debt) |

### 9.2 Company Workspace Menus (`partials/sidebar.blade.php` & `routes/web.php`)

| Menu | Route | Purpose | UI Components | Backend Endpoint | Database | Permission | Primary Action | Data Source | Status |
|---|---|---|---|---|---|---|---|---|---|
| Dashboard | `GET /dashboard` | Executive & operational KPI overview | Metric cards, charts, health summary | `DashboardController` | `websites`, `articles`, `audits`, `seo_issues`, `gsc_*` | Auth + Active | Monitor SEO health | DB + GSC | `Verified` — Working |
| Websites | `GET /websites*` | Multi-website registry, 4-step verification, GSC OAuth/SA/CSV | Website cards, verification wizard, switcher | `WebsiteConnectionController`, `WebsiteGoogleWizardController` | `websites`, `website_user`, `gsc_connections` | Admin or Company Admin | Add/verify website & connect GSC | DB + DNS/HTTP + Google | `Verified` — Working (GSC needs credentials) |
| SEO Analysis > Overview | `GET /seo-analysis` | 5-pillar native SEO overview | Pillar cards, page table | `SeoAnalysisController` | `articles`, `audits`, `seo_issues` | Auth + Active | Review 5 SEO pillars | DB audits | `Verified` — Working |
| SEO Analysis > Site Audit | `GET /audits`, `/audits/{audit}` | Audit runs list & detail | Audit table, check list, score card | `AuditController@index,show,store,status` | `audits`, `audit_checks`, `seo_issues` | Auth (`AuditPolicy`) | Run / inspect SEO audit | Crawler + DB | `Verified` — Working |
| SEO Analysis > Audit History (Compare) | `GET /audits/compare` | Compare two historical snapshots | Side-by-side diff table | `AuditController@compare` | `audits`, `audit_checks` | Auth (`AuditPolicy`) | Compare before/after | DB snapshots | `Verified` — Working (merged under Site Audit nav) |
| SEO Analysis > Pages & Content | `GET /articles*` | Article inventory, CSV/Sitemap/WP import, Yoast sync, auto-audit on open | Filterable table, AJAX search, detail tabs | `ArticleController`, `ArticleSearchController` | `articles`, `audits`, `seo_improvement_logs` | Auth (`ArticlePolicy`) | Import, edit, open article (triggers auto-audit) | DB + WP REST + Sitemap | `Verified` — Working |
| SEO Analysis > SEO Issues | `GET /seo-issues*` | Issue triage & status workflow + validate fix | Filter table, issue detail, history | `SeoIssueController`, `SeoImprovementController` | `seo_issues`, `seo_issue_histories`, `seo_improvement_logs` | Auth (`SeoIssuePolicy`) | Update status / validate fix | DB audits | `Verified` — Working |
| SEO Analysis > AI SEO Assistant | `GET /ai-seo-assistant*` | Gemini-powered SEO recommendations | Article selector, analysis output | `AiSeoAssistantController` | `ai_seo_analyses`, `ai_daily_quotas` | Auth + `feature:ai_assistant` | Generate AI analysis | Gemini API + DB | `Verified` — Requires External Gemini Key & approval |
| Search Intelligence > Keyword Inventory | `GET /keyword-inventory*` | Multi-website keyword hub, Own Pages, SERP, Competitors, Compare Pages | 4-tab detail view, filters, manual import | `KeywordInventoryController` | `keyword_inventory_items`, `keyword_page_appearances`, `keyword_serp_*`, `keyword_page_comparisons` | Auth + Website access | Sync GSC keywords, refresh SERP, compare pages | GSC + SERP API + Manual | `Verified` — **Partially Working** (Own Pages GSC gap, missing UI filters, 0 local SERP config) |
| Search Intelligence > Rank Tracking (BETA) | `GET /ranking-monitor*` | Legacy managed keyword ranking monitor | Keyword list, manual check | `RankingMonitorController` | `managed_keywords`, `serp_rank_snapshots` | Auth + `ranking-beta` | Track managed keywords | `UnconfiguredRankingProvider` (stub!) | `Verified` — **Partially Working / Provider Unconfigured** |
| Search Intelligence > Competitor Intelligence | `GET /competitors*` | Autonomous discovery, competitor crawling, parity & HTML change monitoring | 6-tab hub, discovery trigger, diff view, export | `CompetitorIntelligenceController` | `websites` (`competitor`), `competitor_discovery_runs`, `website_change_logs` | Auth + Website access | Discover/add/crawl/compare competitors | SearXNG/DDG + Crawler | `Verified` — Working (discovery depends on SearXNG/DDG reachability) |
| Search Intelligence > Keyword Monitor (GSC) | `GET /keywords*` | Legacy GSC query monitor | Query list & detail | `KeywordMonitorController` | `keyword_daily_metrics`, `keyword_sync_histories` | Auth + `feature:keyword_monitor` (**default `false`**) | Sync & view GSC queries | GSC | `Verified` — Feature-Flagged OFF |
| Search Intelligence > Article Performance (GSC) | `GET /article-performance*` | Legacy GSC query+page performance | Query+page table | `ArticlePerformanceController` | `keyword_page_metrics`, `keyword_sync_histories` | Auth + `feature:article_performance` (**default `false`**) | View page-query metrics | GSC | `Verified` — Feature-Flagged OFF |
| Search Intelligence > Search Performance | `GET /performance`, `/google/sync-runs` | Official GSC clicks/impressions/CTR/position dashboard | Chart.js trend charts, sync history | `GscPerformanceController` | `gsc_performance_rows`, `gsc_sync_runs` | Auth (`view-performance`) | Sync & filter GSC metrics | GSC API / CSV | `Verified` — Working |
| Reports | `GET /reports`, `/reports/export/*` | 6-preset reporting + PDF & Excel export | Preset filters, preview, export buttons | `ReportController` | `articles`, `audits`, `seo_issues`, `gsc_*` | Auth (`view-reports`, `export-reports`) | Export PDF / XLSX | DB | `Verified` — Working |
| Team & Settings > Team Members | `GET /company/team` | Invite & manage company members | Member list, invite form, role toggle | `CompanyWorkspaceController@team*` | `company_memberships`, `company_invitations` | `company-admin` | Invite/manage staff | DB + Mail | `Verified` — Working |
| Team & Settings > Subscription | `GET /company/subscription` | View active plan, usage meters, request upgrade | Usage bars, plan cards | `CompanyWorkspaceController@subscription*` | `subscriptions`, `subscription_plans`, `usage_records` | `company-admin` | View quota / request plan change | DB (manual billing) | `Verified` — Partially Working (no automated checkout) |
| Team & Settings > Company Settings | `GET /company/settings` | Company profile & data export | Settings form, JSON/archive export | `CompanyWorkspaceController@settings*` | `companies` | `company-admin` | Update company / export data | DB | `Verified` — Working |
| Team & Settings > Company Verification | `GET /company/verification` | Submit legal verification / domain dispute claim | Document upload form, claim list | `CompanyVerificationController` | `company_verification_claims` | `company-admin` | Submit claim | DB + local storage | `Verified` — Working |
| Team & Settings > Support Tickets | `GET /support-tickets*` | Customer helpdesk ticket submission & replies | Ticket table, thread view | `SupportTicketController` | `support_tickets`, `support_ticket_messages` | Auth + Active company | Create & reply to ticket | DB | `Verified` — Working (missing from mobile More sheet!) |
| Team & Settings > AI Usage & Credits | `GET /ai-usage` | User AI quota & usage log | Quota meter, history table | `AiUsageController@index` | `ai_daily_quotas`, `ai_seo_analyses` | Auth + `feature:ai_assistant` | Track personal AI usage | DB | `Verified` — Working |
| Team & Settings > Profile | `GET /profile` | Account info, password change, marketing consent toggle | Profile forms | `ProfileController` | `users` | Auth + Active | Update password / consent | DB | `Verified` — Working |
| Team & Settings > Legacy Admin Menus | `/users`, `/google/connection`, `/settings`, `/monitoring`, `/operations`, `/admin/data-management`, `/admin/subscriptions`, `/ai-usage/admin` | Legacy single-tenant admin tools still mounted under `role:admin` | Forms, job monitor, reset panel, user table | `UserController`, `GoogleConnectionController`, `SettingController`, `MonitoringController`, `OperationsMonitorController`, `AdminDataManagementController`, `AdminSubscriptionController`, `AiUsageController@admin` | Global `users`, `application_settings`, `jobs`, `failed_jobs`, `subscriptions`, `audits`, `seo_issues` | `role:admin` (non-tenant-isolated!) | Manage global settings/users/data | DB | `Verified` — **Security/Overlap Risk** |

### 9.3 Master Admin Console Menus (`layouts/master-admin.blade.php` — `/master-admin/*`)

| Menu | Route | Purpose | UI Components | Backend Endpoint | Database | Permission | Primary Action | Data Source | Status |
|---|---|---|---|---|---|---|---|---|---|
| Dashboard | `GET /master-admin` | Platform KPI overview | Metric cards, recent activity | `MasterAdminController@dashboard` | `companies`, `subscriptions`, `payments`, `jobs` | `master-admin` | Monitor SaaS health | DB | `Verified` — Working |
| Internal Workspace | `GET /master-admin/internal-workspace` | Provision/open internal workspace & account recovery | Workspace cards, recovery queue | `MasterAdminInternalWorkspaceController` | `companies`, `users`, `account_recovery_requests` | `master-admin` | Provision/open workspace, reset/recover user | DB + Mail | `Verified` — Working |
| Companies | `GET /master-admin/companies*` | Tenant CRUD, status toggle, assign plan/add-on, record payment, enter support mode | Company table, detail tabs, support modal | `MasterAdminController@companies*` | `companies`, `subscriptions`, `company_add_ons`, `invoices`, `payments`, `support_sessions` | `master-admin` (no granular `platform_role` check!) | Manage tenants & enter support session | DB | `Verified` — Working (RBAC gap on `platform_role`) |
| Plans & Add-ons | `GET /master-admin/plans*`, `/add-ons*` | Dynamic plan & add-on CRUD, duplicate, toggle, archive | Plan/add-on tables & forms | `MasterAdminController@plans*,addOn*` | `subscription_plans`, `add_ons` | `master-admin` (no `platform_role` check!) | Configure pricing & limits | DB | `Verified` — Working (all paid plans still Draft) |
| Billing & Invoices | `GET /master-admin/billing` | Invoice & manual payment ledger | Invoice & payment tables | `MasterAdminController@billing` | `invoices`, `payments` | `master-admin` | Review manual revenue | DB | `Verified` — Manual only |
| Customer Leads | `GET /master-admin/leads` | CRM view of registered signups & consent status | Leads table, status update | `MasterAdminOperationsController@leads,updateLead` | `customer_leads` | `master-admin` + `hasPlatformCapability('leads')` | Triage signup leads | DB | `Verified` — Working (missing in mobile More sheet) |
| Support Tickets | `GET /master-admin/tickets*` | Platform helpdesk queue + internal notes | Ticket list, thread + internal note toggle | `MasterAdminOperationsController@tickets*` | `support_tickets`, `support_ticket_messages` | `master-admin` + `hasPlatformCapability('tickets')` | Assign, reply, resolve tickets | DB | `Verified` — Working (missing in mobile More sheet) |
| Trial & IP Anti-Abuse | `GET /master-admin/abuse-events`, `PUT /master-admin/trial-settings` | Review signup risk events, IP allow/cooldown/block & edit trial lifecycle settings | Risk table, review actions, trial config form | `MasterAdminOperationsController@abuseEvents,reviewAbuseEvent,updateTrialSettings` | `trial_abuse_events`, `ip_abuse_policies`, `application_settings`, `subscription_plans` | `master-admin` + `hasPlatformCapability('abuse'/'billing')` | Review abuse & edit trial defaults | DB | `Verified` — Working (missing in mobile More sheet) |
| Verification & Disputes | `GET /master-admin/verification-disputes*` | Legal claim review, evidence request, domain transfer | Claim queue, doc download, actions | `MasterAdminDisputeController` | `company_verification_claims`, `company_claim_audit_logs`, `websites` | `master-admin` | Approve/reject claims & transfer domains | DB + Storage | `Verified` — Working |
| Users & Websites | `GET /master-admin/directory` | Cross-tenant user & website directory | Searchable tables | `MasterAdminController@directory` | `users`, `websites` | `master-admin` | Inspect users & domains | DB | `Verified` — Working |
| Google Integration | `GET/PUT /master-admin/google-integration` | Platform OAuth / SA config | Credential settings form | `MasterAdminController@googleIntegration*` | `application_settings` | `master-admin` | Configure Google OAuth | DB / `.env` | `Verified` — Working (missing in mobile More sheet) |
| SERP Providers | `GET /master-admin/serp-provider`, `/serp-providers/*` | Manage Serper/SerpAPI keys, quotas, fallback + Free Discovery (SearXNG/DDG) | Multi-provider CRUD, test button, Free Discovery form | `MasterAdminController@serpProvider*`, `MasterAdminSerpProviderController` | `serp_provider_configs`, `application_settings` | `master-admin` | Configure & test SERP/Discovery providers | DB + External API | `Verified` — Working (0 providers configured locally; missing in mobile More sheet) |
| Email Configuration | `GET/PUT /master-admin/email-provider*` | Configure SMTP/Resend/Brevo + connection/test email | Provider form + test buttons | `MasterAdminController@emailProvider*` | `application_settings`, `email_delivery_logs` | `master-admin` | Configure & test transactional email | DB + Mailer | `Verified` — Working |
| Platform Settings | `GET/PUT /master-admin/platform*` | Audit operational settings (TTL, concurrency, auto-audit), flags | Settings forms | `MasterAdminController@platform*` | `application_settings` | `master-admin` | Tune platform controls | DB | `Verified` — Working |
| System Health | `GET /master-admin/system` | DB, queue, failed jobs, storage, PHP diagnostics | Health status cards | `MasterAdminController@system` | `jobs`, `failed_jobs`, `background_job_runs` | `master-admin` | Monitor runtime health | DB / System | `Verified` — Working |
| Audit Logs | `GET /master-admin/audit-logs` | Immutable platform security/activity log | Filterable log table | `MasterAdminController@auditLogs` | `activity_logs` | `master-admin` | Audit admin & system actions | DB | `Verified` — Working |
| Account | `GET /master-admin/account` | Master Admin profile summary | Account card | `MasterAdminController@account` | `users` | `master-admin` | Inspect Master Admin account | DB | `Verified` — Working |

---

## 10. Functionality Matrix

| Feature | Status | UI | Backend | DB Persistence | Evidence & Key Notes |
|---|---|---|---|---|---|
| **Website Setup & Multi-Website** | `Fully Working` | Yes | Yes | Yes (`websites`, `website_user`) | `WebsiteConnectionController`, `OnboardingController`, `WebsiteConnectionsTest` (`Verified`) |
| **Website Verification (Meta/HTML/DNS)** | `Fully Working` | Yes | Yes | Yes | `WebsiteVerificationService`, `NativeDnsTxtResolver` (`Verified`; live external DNS verification depends on target domain) |
| **Google OAuth & One-Click Wizard** | `Requires External Configuration` | Yes | Yes | Yes (`gsc_connections`) | `GoogleOAuthService`, `WebsiteGoogleWizardController`, `OneClickGoogleOAuthConnectionTest` (`Verified` in mocked tests; live prod redirect URI = `Unknown`) |
| **Google Search Console Sync** | `Partially Working` | Yes | Yes | Yes (`gsc_sync_runs`, `gsc_performance_rows`) | Syncs `["query"]`, `["page"]`, `["date"]` cleanly (`626` local rows `Observed`), **but does not run `["query","page"]` combined dimension**, leaving `keyword_page_appearances` empty (`Verified`) |
| **Website Crawling (SSRF-Safe)** | `Fully Working` | Yes | Yes | Yes (`audits`) | `SafeHttpFetcher`, `DestinationValidator`, `IpSafetyClassifier`, `RobotsPolicyService`, `SafeHttpCrawlerTest` (`Verified`) |
| **Automatic On-Demand Article Audit** | `Fully Working` | Yes | Yes | Yes (`audits`, `audit_checks`) | `OnDemandArticleAuditService` (`Cache::lock` dedup, TTL freshness, fallback on failure), `OnDemandArticleAuditTest` (`Verified`) |
| **Technical SEO & Content Analysis** | `Fully Working` | Yes | Yes | Yes (`audit_checks`, `seo_issues`) | `SeoAuditService`, `RuleRegistry`, `HtmlDocumentParser`, `SeoScoringService`, `SeoRuleEngineTest` (`Verified`) |
| **WordPress Post & Yoast Sync** | `Requires External Configuration` | Yes | Yes | Yes (`articles`) | `WordPressPostSyncService`, `YoastFocusKeyphraseResolver`, `YoastFocusKeyphraseIntegrationTest` (`Verified`; requires `WP_REST_*` credentials & custom field exposure) |
| **Keyword Discovery & Inventory** | `Partially Working` | Yes | Yes | Yes (`keyword_inventory_items`) | GSC & internal sync works (`208` local items `Observed`), **but Own Pages (`keyword_page_appearances = 0`) fails to populate without `["query","page"]` GSC sync or active SERP** (`Verified`) |
| **Rank Tracking (Legacy Beta)** | `Requires External Configuration` | Yes | Yes | Yes (`managed_keywords`, `serp_rank_snapshots`) | Bound to `UnconfiguredRankingProvider` in `AppServiceProvider:58` — cannot auto-fetch ranks (`Verified`) |
| **SERP / Serper Integration** | `Partially Working` | Yes | Yes | Yes (`serp_provider_configs`, `keyword_serp_*`) | Backend adapters (`SerperSerpProvider`, `SerpApiSerpProvider`) & tests pass, **but 0 rows configured locally, UI lacks marketplace/domain_group filters & badges, Serper rejects `mobile` context, and only parses `organic` array** (`Verified`) |
| **Competitor Discovery (Free)** | `Requires External Configuration` | Yes | Yes | Yes (`competitor_discovery_runs`, `websites`) | `AutonomousCompetitorDiscoveryService` + `SearxngDiscoveryProvider` + `DuckDuckGoDiscoveryProvider`; depends on live SearXNG instance (`https://searx.securesystem.id` in local settings) (`Verified`) |
| **Competitor Crawling & Parity** | `Fully Working` | Yes | Yes | Yes (`websites`, `audits`, `website_change_logs`) | `UnifiedCompetitorAnalysisService`, `CrawlCompetitorWebsiteJob`, `CompetitorFeatureParityTest` (`Verified`) |
| **Article vs Competitor Comparison** | `Fully Working` | Yes | Yes | Yes (`keyword_page_comparisons`) | `PageComparisonService`, `KeywordInventoryController@comparePages` (`Verified`) |
| **Weekly Monitoring (SERP & HTML Diff)** | `Requires External Configuration` | Partial | Yes | Yes (`website_change_logs`, `keyword_serp_snapshots`) | Scheduled in `routes/console.php` (`app:run-weekly-serp-tracking`, `app:monitor-competitor-changes`), requires live cron + queue worker (`Verified` in code; prod cron = `Unknown`) |
| **Reporting (PDF & Excel)** | `Fully Working` | Yes | Yes | Read-only export | 6 presets, `PdfReportExporter`, `ExcelReportExporter`, `SpreadsheetCellSanitizer`, `ReportingAndOperationsTest` (`Verified`) |
| **AI SEO Assistant & Credits** | `Requires External Configuration` | Yes | Yes | Yes (`ai_seo_analyses`, `ai_daily_quotas`) | `GeminiSeoAssistantService`, `AiQuotaService`, `AiSeoAssistantAndCreditsTest` (`Verified`; `0` local analyses run; requires valid Gemini API key & admin data-sharing consent) |
| **Subscription, Plans & Add-ons** | `Partially Working` | Yes | Yes | Yes (`subscription_plans`, `subscriptions`, `add_ons`) | Dynamic DB CRUD works in Master Admin, **but all paid plans & add-ons are Draft with price 0, and legacy `SubscriptionEntitlementService` duplicates `CompanyEntitlementService`** (`Verified`) |
| **Billing & Automated Payments** | `Not Implemented` (Automated) / `Fully Working` (Manual) | Yes (Manual) | Stub | Yes (`invoices`, `payments`) | `PaymentGatewayInterface` is bound to `NullPaymentGateway`; only manual payment recording by Master Admin works (`Verified`) |
| **Support Ticketing & Leads CRM** | `Fully Working` | Yes | Yes | Yes (`support_tickets`, `customer_leads`) | `SupportTicketController`, `MasterAdminOperationsController`, `SaasMaturityOverhaulTest` (`Verified`; missing mobile nav links) |
| **Anti-Abuse & Trial Lifecycle** | `Partially Working` | Yes | Yes | Yes (`trial_abuse_events`, `ip_abuse_policies`) | HMAC scoring & lifecycle command work in tests, **but `phone_field_present` bypass weakens phone-reuse detection on direct POST & live cron execution is `Unknown`** (`Verified`) |
| **User & Company Management** | `Partially Working` | Yes | Yes | Yes (`users`, `companies`, `company_memberships`) | Multi-tenant Company Admin team management works, **but legacy `/users` is globally unscoped under `role:admin`** (`Verified`) |
| **Master Admin Control Plane** | `Partially Working` | Yes | Yes | Yes | Rich operational console, **but `MasterAdminController` lacks `hasPlatformCapability()` enforcement for sub-roles (`support_agent`/`billing_support`/`technical_support`)** (`Verified`) |

---

## 11. Workflow Diagrams

### 11.1 Registration & Onboarding Workflow (`Verified`)

```mermaid
flowchart LR
    A["GET /register\n(Working)"] --> B["POST /register\nValidate Name, Email, Consent,\nPhone (BROKEN: optional if\nphone_field_present omitted)"]
    B --> C["TrialAbuseService::evaluateSignup\nHMAC IP + Phone + Domain + Email\n(Automated / Working)"]
    C -->|Blocked| X["Reject with Cooldown/Abuse Error\n(Working)"]
    C -->|Allowed| D["Create User + CustomerLead\n& Auth::login\n(Automated / Working)"]
    D --> E["EmailOtpService::issue\nSend 6-digit OTP\n(Requires External Integration:\nSMTP/Resend/Brevo)"]
    E --> F["POST /verify-email-otp\nMark email_verified_at\n(Working)"]
    F --> G["GET /onboarding\nInline SaasCatalogSeeder::run!\n(Working / Tech Debt)"]
    G --> H["Step 1: POST /onboarding/company\nCreate Company & Owner Membership\n(Automated / Working)"]
    H --> I["Step 2: POST /onboarding/plan\nStart Configurable Trial\n(Automated / Working)"]
    I --> J["Step 3: POST /onboarding/website\nAdd First Website\n(Working)"]
```

### 11.2 Website Onboarding & GSC Connection Workflow (`Verified`)

```mermaid
flowchart LR
    W1["Add Website\n(/onboarding/website or /websites)\n(Working)"] --> W2["Check Domain Conflict\nCompanyIdentityProtectionService\n(Automated / Working)"]
    W2 --> W3["Choose Verification\nMeta Tag / HTML File / DNS TXT\n(Working)"]
    W3 --> W4["POST /websites/{id}/verify\nHTTP/DNS Verification Check\n(Requires External Integration)"]
    W4 --> W5{"Choose GSC Mode\n(3 Overlapping Paths)"}
    W5 -->|"One-Click OAuth"| W6A["/websites/{id}/google/wizard\n-> /google/connect -> callback\n(Requires External Integration)"]
    W5 -->|"Service Account"| W6B["POST /websites/{id}/connect-service-account\n(Manual + External Integration)"]
    W5 -->|"CSV Fallback"| W6C["POST /websites/{id}/gsc-csv/import\n(Manual / Working)"]
    W6A & W6B --> W7["Select/Map GSC Property\n(Working)"]
    W7 --> W8["Dispatch SyncGscPerformanceJob\n& ImportSitemapJob / WP Sync\n(Automated — Requires Queue Worker)"]
```

### 11.3 Automatic On-Demand Article Audit Workflow (`Verified`)

```mermaid
flowchart LR
    A1["User Opens GET /articles/{id}\n(Working)"] --> A2["OnDemandArticleAuditService::resolveForArticleView\nCheck Last Completed Audit + TTL +\nRules/Crawler Version + Fingerprint\n(Automated / Working)"]
    A2 -->|"Fresh (< TTL)"| A3["Serve Shared Completed Audit\nZero New Jobs\n(Automated / Working)"]
    A2 -->|"In-Flight Exists"| A4["Reuse Queued/Running Audit\nShow Old Result + Updating Banner\n(Automated / Working)"]
    A2 -->|"Recent Failure (<15m)"| A5["Preserve Last Completed Result\nPrevent Retry Loop\n(Automated / Working)"]
    A2 -->|"Never Audited / Stale / Changed"| A6["Cache::lock Atomic Dedup\nCheck Global & Workspace Caps\n(Automated / Working)"]
    A6 --> A7["Dispatch RunSeoAuditJob\n(Requires Queue Worker)"]
    A7 --> A8["SafeHttpFetcher (SSRF/Robots)\n-> HtmlDocumentParser -> RuleRegistry\n-> SeoScoringService\n(Automated / Working)"]
    A8 --> A9["Persist Immutable Snapshot\n(audits + audit_checks + seo_issues)\n(Automated / Working)"]
```

### 11.4 Keyword Inventory & SERP Intelligence Workflow (`Verified`)

```mermaid
flowchart LR
    K1["GSC Sync\nGscSyncService\n(Working — Syncs query & page SEPARATELY)"] --> K2["KeywordInventoryService::syncForWebsite\nImports Queries + Internal Focus Keywords\n(Working — 208 local items)"]
    K2 --> K3["Map Own Pages from GSC\nRequires dimension_schema=[query,page]\n(BROKEN / MISSING in default GSC sync -> 0 rows)"]
    K2 --> K4{"Trigger SERP Check\nManual Refresh or Weekly Cron"}
    K4 --> K5["SerpSnapshotService::captureFromProvider\n-> SerpRequestService (Quota Check)\n(Requires External Integration:\n0 local SERP configs)"]
    K5 --> K6["SerperSerpProvider / SerpApiSerpProvider\n(Serper: organic only, desktop only,\ndefault Top 20)"]
    K6 --> K7["SerpDomainClassifier\nOwn vs Competitor vs Marketplace/Social/News\n(Working in backend)"]
    K7 --> K8["Persist keyword_serp_snapshots,\nkeyword_serp_results & keyword_page_appearances\n(Working)"]
    K8 --> K9["UI Display: keyword-inventory/show.blade.php\n(PARTIAL/BROKEN UI: hides marketplace/domain_group\nfilters & labels all non-own as 'Competitor' in All tab)"]
    K8 --> K10["compareWeeklyMovement()\nSame country/lang/device/provider\n(Automated / Working)"]
```

### 11.5 Subscription, Trial & Data Retention Lifecycle (`Verified`)

```mermaid
flowchart LR
    S1["Onboarding Selects Free Trial\nStatus: trial\n(Automated / Working)"] --> S2["Daily Scheduler\napp:process-trial-lifecycle (01:30)\n(Requires Cron Active)"]
    S2 --> S3["Reminders: 3d & 1d before end\n(Requires External Mail Provider)"]
    S2 -->|"trial_ends_at past"| S4["Transition -> grace_period\nRead-Only + Export Allowed\nSet deletion_scheduled_at\n(Automated / Working)"]
    S4 -->|"Upgrade / Payment"| S5["Master Admin Assigns Paid Plan\n(Manual Billing — Payment Gateway MISSING)\nCancels deletion_scheduled_at"]
    S4 -->|"grace_ends_at past"| S6["Transition -> expired\nSend 3d Deletion Imminent Notice\n(Automated / Working)"]
    S6 -->|"deletion_scheduled_at past"| S7["purgeExpiredWorkspaceData()\nDB Transaction + lockForUpdate()\nForce-delete tenant operational data\nNever touches Internal workspaces\n(Automated / Working)"]
```

---

## 12. Security Audit

Strictly read-only code & dependency audit (`Verified`). No destructive or penetration testing performed.

### 12.1 Security Controls Verified Present (`Verified`)

- **Security Headers (`app/Http/Middleware/AddSecurityHeaders.php`):** `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, strict `Content-Security-Policy` (when Vite HMR `public/hot` absent), `HSTS` on HTTPS, `Cache-Control: no-store` on authenticated responses.
- **CSRF & Session:** Standard Laravel web middleware CSRF protection; session regeneration on login/registration (`AuthenticatedSessionController`, `RegisteredUserController`); `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`.
- **SSRF Protection (`app/Services/Seo/Crawler/DestinationValidator.php`, `IpSafetyClassifier.php`, `FreeDiscoveryConfigService.php`):** Host allowlist validation, DNS resolution to public IPs only (blocks private/loopback/link-local/metadata IPs), redirect chain & loop protection, DomPDF `isRemoteEnabled = false`.
- **Spreadsheet Formula Injection Protection (`app/Services/Reports/SpreadsheetCellSanitizer.php`):** Sanitizes leading `=`, `+`, `-`, `@`, `\t`, `\r` and uses `DataType::TYPE_STRING`.
- **Encrypted Secret Storage:** Credentials for SERP providers (`SerpCredentialManager`), GSC OAuth tokens, and Email provider keys use Laravel encryption (`Crypt`).
- **Rate Limiting (`app/Providers/AppServiceProvider.php`):** Custom limiters `sensitive-mutations` (30/min), `report-exports` (15/min), `otp-requests` (5/min per IP+email), `otp-verify` (10/min per IP), plus login (15/min) and register (10/min).
- **Support Session Guard (`app/Http/Middleware/EnforceSupportSessionReadOnly.php`):** Enforces read-only mode during Master Admin support sessions and blocks destructive/billing actions even in read-write support mode.
- **Password Hashing:** Bcrypt (`'password' => 'hashed'` cast on `User`).

### 12.2 Risk Classification of Security Findings

| Severity | Finding | Evidence | Impact |
|---|---|---|---|
| **Critical / High** | **47 Known Security Advisories across 13 Composer Packages** (`laravel/framework 13.45.0` [6], `symfony/http-foundation` [8], `masterminds/html5` [8], `symfony/mime` [5], `symfony/routing` [3], `guzzlehttp/guzzle` [1], `egulias/email-validator` [2], etc.) | `Verified` — `composer audit --no-interaction --format=json` | Unpatched framework/HTTP/HTML-parser CVEs in production dependencies. |
| **High** | **Legacy `role:admin` Routes Bypass Multi-Tenant Isolation** — `/users`, `/admin/data-management/reset`, `/admin/subscriptions`, `/operations`, `/settings`, `/google/connection`, `/ai-usage/admin` are gated only by `middleware('role:admin')` (`User::isAdmin()`). `UserController::index()` queries `User::query()` across all tenants; `AdminDataManagementController::reset()` resets audits/issues globally. | `Verified` — `routes/web.php:583-650`, `UserController.php:20`, `AdminDataManagementController.php:24` | Any user holding legacy `role=admin` (even with `is_master_admin=false`) can view all platform users and trigger global SEO data resets. |
| **High** | **Granular `platform_role` RBAC Not Enforced in `MasterAdminController`** — `EnsureMasterAdmin` only checks `isMasterAdmin()`. Only `MasterAdminOperationsController` calls `hasPlatformCapability()`. `MasterAdminController` (companies, plans, billing, Google/SERP/Email credentials, support-enter), `MasterAdminDisputeController`, `MasterAdminInternalWorkspaceController`, and `MasterAdminSerpProviderController` perform zero `hasPlatformCapability()` checks. | `Verified` — `EnsureMasterAdmin.php:18`, `Select-String hasPlatformCapability` across `app/Http/Controllers/*.php` | A `support_agent`, `billing_support`, or `technical_support` account with `is_master_admin=true` gains full super-admin control over plans, credentials, and tenant support sessions. |
| **Medium** | **Mandatory Phone Registration & Anti-Abuse Bypass via Client Field** — `RegisteredUserController::store()` checks `$requirePhone = $request->boolean('phone_field_present', false);` making `phone_number` nullable if a client submits POST `/register` without `phone_field_present=1`. | `Verified` — `app/Http/Controllers/Auth/RegisteredUserController.php:51,57` | Bots or attackers can bypass required phone entry and evade `phone_reused` (+45 points) anti-abuse scoring. |
| **Medium** | **CSP Allows `'unsafe-inline'` for Styles (`style-src 'self' 'unsafe-inline'`)** | `Verified` — `app/Http/Middleware/AddSecurityHeaders.php:26` | Minor weakening of style CSP hardening (scripts remain strict `'self'`). |
| **Medium** | **No Payment Webhook Signature Verification Implemented** — `NullPaymentGateway` stub only; no live gateway webhook handler exists yet. | `Verified` — `AppServiceProvider.php:60`, `NullPaymentGateway.php` | Risk if commercial billing is activated without implementing signed idempotent webhooks. |
| **Low** | **No Account Lockout Beyond Per-Minute IP/User Throttling** — Login has `throttle:15,1`, OTP verify `10/min`, but no progressive lockout or MFA/2FA for Master Admin accounts. | `Verified` — `routes/web.php:80`, `AppServiceProvider.php` | Brute-force resilience relies solely on rate limits; Master Admin lacks 2FA. |
| **Informational** | **Production Secrets, File Permissions, SSL/TLS, Backup Encryption, & Live DAST/Pentest** | `Unknown` | Not accessible from read-only local repository audit. |

---

## 13. Role and Permission Matrix

Source: `app/Models/User.php`, `app/Enums/UserRole.php`, `app/Enums/CompanyRole.php`, `app/Http/Middleware/*`, `app/Policies/*`, `routes/web.php` (`Verified`).

| Role / Layer | Identifier in DB | Intended Scope | Actual Verified Access | Notable Gap |
|---|---|---|---|---|
| **Platform Admin (Master Admin)** | `is_master_admin=1`, `platform_role='platform_admin'` (or null) | Full platform control plane (`/master-admin/*`) + Controlled Support Mode | All 75 `/master-admin/*` routes + all `role:admin` routes (`isAdmin()` returns true for Master Admin) | Clean full access, lacks 2FA |
| **Support / Billing / Technical Support** | `is_master_admin=1`, `platform_role` in `{support_agent, billing_support, technical_support}` | Least-privilege subset of Master Admin (`hasPlatformCapability`) | Restricted ONLY on `/master-admin/tickets`, `/leads`, `/abuse-events`, `/trial-settings`; **unrestricted** on all other `/master-admin/*` routes (`MasterAdminController`, etc.) | **High RBAC Gap** (`Verified`) |
| **Legacy Admin** | `role='admin'`, `is_master_admin=0` | Legacy single-company administrator | Denied `/master-admin/*` (403), **allowed** all global `/users`, `/settings`, `/operations`, `/admin/data-management`, `/admin/subscriptions`, `/google/connection` | **High Multi-Tenant Isolation Gap** (`Verified`) |
| **Company Admin / Owner** | `company_memberships.role='company_admin'` | Active company team, websites, subscription, settings, verification | `/company/*`, `/websites*`, full workspace SEO/Keyword/Competitor/Report/Ticket routes; denied `/master-admin/*` & legacy `role:admin` | Properly isolated to active company (`Verified`) |
| **Management** | `role='management'` (default for self-registered users!) | Read/report/executive oversight | Dashboard, performance, reports, view articles/audits/issues; mutations restricted by policies unless also `company_admin` | Role dualism: `users.role` vs `company_memberships.role` (`Verified`) |
| **SEO Staff** | `role='seo_staff'` | Operational SEO execution | Create/edit articles, run audits, update SEO issues, sync keywords, AI assistant; denied delete article (`ArticlePolicy` — DEC-005) & admin settings | Enforced via Policies (`Verified`) |
| **Viewer** | `role='viewer'` | Read-only workspace access | Read-only views; mutating actions blocked by policies & `canMutate()` checks | Enforced (`Verified`) |

---

## 14. Pricing and Subscription Architecture

### 14.1 Data Model (`Verified`)

- **Plans (`subscription_plans`):** 6 seeded rows in local DB (`free_trial` active, `internal` active, and `starter`, `growth`, `business`, `enterprise` all **`status='draft', is_active=0, price_amount=0`**).
- **Add-ons (`add_ons`):** 8 seeded rows (`extra_website`, `extra_team_seats`, `ai_credits_pack`, `crawl_capacity_pack`, `extended_history`, `advanced_reporting`, `whitelabel_reports`, `additional_storage`), **all `status='draft', is_active=0, price_amount=0`**.
- **Subscriptions (`subscriptions`):** Stores `company_id`, `user_id`, `subscription_plan_id`, `status`, `billing_cycle`, `is_internal_exempt`, `trial_starts_at`, `trial_ends_at`, `starts_at`, `ends_at`, `grace_ends_at`, `deletion_scheduled_at`, `deleted_data_at`, `custom_limits` (JSON), `plan_snapshot` (JSON — freezes contracted plan terms so future price edits do not silently mutate active contracts).
- **Billing & Payment (`invoices`, `payments`):** Manual invoice generation and verified payment recording via `CompanyEntitlementService::recordManualPayment()`. `PaymentGatewayInterface` is bound to `NullPaymentGateway` (`AppServiceProvider.php:60`).

### 14.2 Configuration Hardcoding Audit Matrix (`Verified`)

| Configuration | Database Driven | Hardcoded | Master Admin Editable | Evidence |
|---|---|---|---|---|
| **Trial Duration (Days)** | Yes (`application_settings` + `subscription_plans.trial_days`) | Fallback constant `DEFAULT_TRIAL_DAYS = 7` | Yes (`/master-admin/abuse-events` -> `PUT /master-admin/trial-settings`, `/master-admin/plans`) | `SubscriptionSettingsService.php:27,138` — **Drift Observed:** local DB `free_trial.duration_days = 14` while `trial_days = 7` |
| **Max Articles (Trial / Plan)** | Yes (`subscription_plans.max_articles` + `application_settings`) | Fallback `DEFAULT_TRIAL_MAX_ARTICLES = 10` | Yes (`/master-admin/plans`, `/master-admin/trial-settings`) | **Drift Observed:** local DB `free_trial.max_articles = 300`, whereas code constant default is `10` until Master Admin saves trial settings (`syncFreeTrialPlan()`) |
| **AI Credits (Daily / Monthly)** | Yes (`subscription_plans.ai_credits_*` + `ai_user_quota_overrides`) | Fallback `DEFAULT_TRIAL_AI_CREDITS = 5` | Yes (`/master-admin/plans`, `/ai-usage/admin`) | `SubscriptionSettingsService.php:35`, `AiQuotaService.php` |
| **Crawl URL Limits** | Yes (`subscription_plans.max_crawls_per_month`) | Fallback `DEFAULT_TRIAL_MAX_CRAWLS = 30` | Yes (`/master-admin/plans`, `/master-admin/trial-settings`) | `SubscriptionSettingsService.php:37` |
| **User / Team Seat Limits** | Yes (`subscription_plans.max_users` + `extra_team_seats` add-on) | None (plan row values) | Yes (`/master-admin/plans`, `/master-admin/add-ons`) | `CompanyEntitlementService.php:79,205` |
| **Website Limits** | Yes (`subscription_plans.max_websites` + `extra_website` add-on) | Fallback `DEFAULT_TRIAL_MAX_WEBSITES = 1` | Yes (`/master-admin/plans`, `/master-admin/trial-settings`) | `CompanyEntitlementService.php:205` |
| **Feature Restrictions** | Yes (`subscription_plans.features` JSON + `add_ons.entitlement_key`) | Feature key names in code (`seo_checker`, `ai_assistant`, etc.); global module flags in `config/seo.php` | Partial (Plan JSON editable in `/master-admin/plans`; `config/seo.php` flags require `.env`) | `CompanyEntitlementService.php:174`, `config/seo.php:48-53` |
| **Plan Price & Annual Price** | Yes (`subscription_plans.price_amount`, `annual_price_amount`) | Currency defaults to `'IDR'` in manual payment (`CompanyEntitlementService.php:461`) | Yes (`/master-admin/plans`) | Currently `0` on all 6 seeded plans in local DB |
| **Grace Period & Retention Purge Days** | Yes (`application_settings`) | Fallbacks `7` days grace / `30` days purge | Yes (`/master-admin/trial-settings`) | `SubscriptionSettingsService.php:29-31` |
| **Commercial vs Internal Mode** | Yes (`application_settings.subscription_mode`) | Fallback `SubscriptionMode::Internal` | Yes (`/admin/subscriptions` & `/master-admin/trial-settings`) | `SubscriptionSettingsService.php:39-47` |

- **Does changing a plan require re-coding? (`Verified`):** **No** for pricing, quotas, trial days, grace period, add-on increments, and plan activation — all are database-driven and editable in Master Admin. **Yes** only for adding brand-new payment gateways (currently `NullPaymentGateway`), new global feature flags in `config/seo.php`, or non-IDR manual invoice currency.

---

## 15. Trial System

- **Start Trigger (`Verified`):** Self-serve onboarding step 2 (`OnboardingController::selectPlan()`, `POST /onboarding/plan`) assigns `SubscriptionStatus::Trial` and sets `trial_starts_at = now()`, `trial_ends_at = now()->addDays($trialDays)`.
- **Article Counting Method (`Verified`):** `CompanyEntitlementService::usageSummary()` counts canonical active articles using `DISTINCT normalized_url_hash` (`CompanyEntitlementService.php:207-211`) so URL variations are not double-counted.
- **Expiry, Grace Period & Scheduled Purge (`Verified`):**
  - `CompanyEntitlementService::resolveForCompany()` transitions expired trials to `GracePeriod` (setting `grace_ends_at` and `deletion_scheduled_at`) and expired grace periods to `Expired`.
  - `TrialLifecycleService::processAll()` (scheduled daily at `01:30 Asia/Jakarta` via `app:process-trial-lifecycle`) sends non-spammy lifecycle reminders (`trial_ending_3d`, `trial_ending_1d`, `grace_period_active`, `deletion_imminent_3d`) and runs `purgeExpiredWorkspaceData()` inside `DB::transaction()` with `lockForUpdate()`, skipping `is_internal` / `is_internal_exempt` workspaces.
  - Upgrading or reactivating clears `deletion_scheduled_at` (`CompanyEntitlementService.php:321`).
- **Sidebar Countdown (`Verified`):** Server-derived `sidebarSubscriptionSummary()` rendered in `resources/views/partials/sidebar.blade.php:208-227` (hidden for Internal workspaces).
- **Verified Gaps:**
  1. Seeded local DB `free_trial` row still has `max_articles = 300`, `duration_days = 14`, `trial_days = 7` (mismatch with code default `10` articles until saved via Master Admin).
  2. Automatic execution of reminders and scheduled purge depends on live cron (`schedule:run`) and external mail provider (`Unknown` in production).

---

## 16. Anti-Abuse System

- **Implementation (`Verified` — `app/Services/Security/TrialAbuseService.php`):**
  - **Privacy-Preserving Identifiers:** Uses HMAC-SHA256 keyed by `APP_KEY` for `ip_hmac` and `phone_hash`, storing only masked network prefix (`/24` IPv4, `/48` IPv6) in `trial_abuse_events` with 90-day retention (`pruneExpiredRecords()`).
  - **Multi-Signal Risk Scoring:**
    - `ip_burst_moderate` (>=3 signups/24h): `+25`, `ip_burst_high` (>=6 signups/24h): `+45`
    - `phone_reused`: `+45`
    - `website_domain_reused`: `+35`
    - `disposable_email` (8 hardcoded domains: mailinator, guerrillamail, tempmail, 10minutemail, yopmail, trashmail, sharklasers, throwawaymail): `+35`
    - `company_name_duplicate`: `+20`
  - **Shared-NAT Protection:** Single IP burst signal alone is capped at score `55` (`review_required`, never hard-blocked alone).
  - **Decision Thresholds:** `<30 normal`, `30-59 review_required` (allowed), `60-84 temporary_restricted` (blocked), `>=85 confirmed_abuse` (blocked).
  - **Master Admin Controls:** `/master-admin/abuse-events` allows `exempt` (90-day allowlist), `confirm_abuse` (14-day cooldown), or `restore`.
- **Verified Weaknesses:**
  1. `RegisteredUserController::store()` only enforces required `phone_number` when `phone_field_present=1` is posted — direct HTTP POST without that field bypasses `phone_reused` scoring.
  2. Disposable email list has only 8 hardcoded domains.
  3. `APP_KEY` rotation invalidates historical `ip_hmac` and `phone_hash` correlations (`Inferred`).

---

## 17. Registration and Customer Data

- **Data Collected at Registration (`Verified` — `RegisteredUserController::store()`):**
  - `name` (required, max 120)
  - `company_name` (optional, max 160 — stored in session to prefill onboarding)
  - `email` (required, unique, lowercased)
  - `phone_country_code` + `phone_number` (normalized to E.164 via `PhoneNumberNormalizer`; required only if `phone_field_present` truthy)
  - `password` (min 8, confirmed, Bcrypt hashed)
  - `accept_terms` (required accepted)
  - `marketing_consent` (optional boolean, timestamped with `MARKETING_CONSENT_VERSION = 'v1.0-2026-12'`, revocable in `/profile`)
  - `plan_interest` & `registration_source` (`utm_source`)
- **Customer CRM Persistence (`Verified`):** Every signup creates a `customer_leads` record visible to Master Admin at `/master-admin/leads` and updated during onboarding (`company_id`, `trial_status`).
- **Verification Status (`Verified`):**
  - **Email OTP:** Implemented via `EmailOtpService` (6-digit code, expiry, cooldown, delivery audit in `email_delivery_logs`). Requires live SMTP/Resend/Brevo; in `log` mode it warns the user that no email was sent to Gmail.
  - **Phone Verification (SMS/WhatsApp OTP):** **Not Implemented** (`users.phone_verified_at` column exists in schema, but no SMS/WhatsApp provider or OTP flow populates it).
- **Company Creation & Ownership (`Verified`):** Created at Onboarding Step 1 (`OnboardingController::storeCompany()`), attaching creator as `CompanyRole::CompanyAdmin` in `company_memberships` and marking `companies.verification_status = EmailVerified` (distinct from legal `Verified` status via `/company/verification`).


---

## 18. SEO Engine

- **Pipeline Architecture (`Verified` — `app/Services/Seo/SeoAuditService.php`):**
  1. **Fetch:** `SafeHttpFetcher::fetchHtml()` validates URL, host allowlist (`DomainAllowlistService`), DNS-to-public-IP pinning (`DestinationValidator`, `IpSafetyClassifier`), `robots.txt` (`RobotsPolicyService`), byte cap (`5 MB`), timeouts (`15s` / `5s`), and redirect chain/loop cap (`max_redirects = 5`, configurable).
  2. **Parse:** `HtmlDocumentParser::parse()` extracts title, meta description, canonical, robots meta, OG tags, H1–H6 heading hierarchy, main content word count, images (alt & dimensions), and internal/external links into `ParsedHtmlDocument`.
  3. **Rule Evaluation:** `RuleRegistry` executes 18 deterministic rule classes across 5 groups:
     - **Technical (5):** `TechHttpRule`, `TechIndexabilityRule`, `TechRobotsRule`, `TechSitemapRule`, `TechUrlRule`
     - **Metadata (4):** `MetaTitleRule`, `MetaDescriptionRule`, `MetaCanonicalRule`, `MetaOpenGraphRule`
     - **Content (3):** `ContentH1Rule`, `ContentHeadingHierarchyRule`, `ContentMainRule`
     - **Keyword (5):** `KeywordTitleRule`, `KeywordDescriptionRule`, `KeywordH1Rule`, `KeywordSlugRule`, `KeywordBodyRule` (conditional on `focus_keyword` presence)
     - **Image & Link (4):** `ImageAltRule`, `ImageDimensionsRule`, `LinkInternalRule`, `LinkValidityRule`
  4. **Scoring:** `SeoScoringService` computes weighted deterministic SEO score (`scoring.version = 1.0`, provisional coverage threshold `80.0%`). AI outputs **never** overwrite the deterministic SEO score (`Verified`).
  5. **Issue & Improvement Tracking:** `SeoIssueService` persists normalized issues (`seo_issues`) with status transition logs (`seo_issue_histories`), human-readable explanations (`SeoIssueExplanationCatalog`), and before/after fix validation (`SeoImprovementTrackingService` -> `seo_improvement_logs`).
- **WordPress & Yoast Integration (`Verified`):**
  - `WordPressPostSyncService` + `ArticleTitleResolver` (priority: WP REST `title.rendered` -> HTML `<title>` -> `og:title` -> H1).
  - `YoastFocusKeyphraseResolver` sends `context=edit` and `Cache-Control: no-cache` with Basic Auth (`WP_REST_USERNAME`, `WP_REST_APP_PASSWORD`) when both credentials exist, preserving existing keywords on `STATUS_UNAVAILABLE`.

---

## 19. Automatic Audit Engine

- **Implementation (`Verified` — `app/Services/Seo/OnDemandArticleAuditService.php`):**
  - **Trigger:** Opening an article detail page (`GET /articles/{article}`) invokes `OnDemandArticleAuditService::resolveForArticleView()`. Never runs a synchronous crawl during page load.
  - **Shared Results & Tenant Isolation:** Deterministic deduplication key `sha256("audit:{company_id}:{website_id}:{url_hash}:{crawler_version}:{rules_version}")` (`buildDedupKey()`, line 42). Results are shared among users of the **same company** and isolated across tenants.
  - **Atomic Deduplication (`enqueueDeduplicatedAudit()`, line 209):** Uses `Cache::lock('lock:on_demand_audit:' . $dedupKey, 10)->block(5, ...)` and re-checks for existing `Queued`/`Running` audits inside the lock — ensuring 5 concurrent users opening the same article create **1** background `RunSeoAuditJob`, not 5 (`Verified` by `tests/Feature/OnDemandArticleAuditTest.php`).
  - **Freshness & Content Fingerprint (`evaluateOutdatedReason()`, line 284):** Re-audits only if `never_audited`, `article_changed` (`content_fingerprint` mismatch), `rules_version_changed`, `crawler_version_changed`, or `expired_ttl` (configurable via `AuditOperationalConfigService` in Master Admin Platform Settings).
  - **Failure Fallback & Retry Loop Prevention (`resolveForArticleView()`, line 142):** Always keeps `$lastCompleted` visible while refreshing (`state = 'updating'`) or after failure (`state = 'failed_with_fallback'`), and suppresses automatic re-dispatch for 15 minutes after a failure.
  - **Concurrency Caps:** Enforces both `maxConcurrentGlobal()` and `maxQueuedPerWorkspace()`.
  - **Before/After History:** Every execution creates an immutable `audits` row; `/audits/compare` (`AuditComparisonService`) compares historical snapshots.
- **Verified Limitations / Dependencies:**
  - Relies on an active Laravel queue worker (`QUEUE_CONNECTION=database`). If no queue worker is running, auto-enqueued audits stay `queued` indefinitely (`Inferred`).
  - `Cache::lock()` uses the configured cache driver (`CACHE_STORE=database` locally); under high contention across many tenants, DB cache locks can bottleneck compared to Redis (`Inferred`).

---

## 20. GSC Integration

- **Supported Auth Modes (`Verified`):**
  1. **One-Click OAuth 2.0:** `GoogleOAuthService`, `GoogleConnectionController@connect,callback`, `WebsiteGoogleWizardController` (read-only scope `webmasters.readonly`, state token validation, encrypted refresh/access tokens in `gsc_connections`).
  2. **Service Account:** `GoogleServiceAccountService` (`POST /websites/{website}/connect-service-account` and legacy `/google/service-account`).
  3. **Manual CSV Import Fallback:** `GscCsvImportService` (`POST /websites/{website}/gsc-csv/preview,import`).
- **Sync Pipeline (`Verified`):**
  - `SyncGscPerformanceJob` -> `GscSyncService` -> `GscSearchAnalyticsClient` & `GscSitesClient` (via Laravel HTTP Client / Guzzle, DEC-009).
  - Scheduled daily at `02:30 Asia/Jakarta` via `app:dispatch-gsc-sync` (`routes/console.php:12`).
- **Local Observed State (`Observed`):**
  - `.env`: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` are `[SET]`.
  - DB: `gsc_connections = 4`, `gsc_performance_rows = 626`, active website `id=1` has `gsc_auth_mode = 'oauth'`, `gsc_connection_status = 'connected'`.
  - Recent `gsc_sync_runs` (`id=14, 15` on `2026-12-31 15:09`): `dimension_schema = ["page"]` (`67` rows) and `dimension_schema = ["query"]` (`117` rows). **No run exists with `dimension_schema = ["query", "page"]`.**
- **Verified Gaps:**
  - Three overlapping GSC entry points (`/google/connection`, `/websites/{website}`, `/websites/{website}/google/wizard`) confuse operators.
  - Default GSC sync does not fetch combined `["query", "page"]` rows, breaking automatic GSC-based Own Page mapping inside Keyword Inventory.

---

## 21. SERP / Serper Integration (Deep-Dive Investigation)

Strictly read-only code & DB audit (zero external/paid API calls made).

### 21.1 Verified Technical Architecture

| Layer | File & Class | Verified Details |
|---|---|---|
| **Adapter Registry** | `app/Services/Serp/SerpProviderRegistry.php` | Whitelist of only 2 adapters: `SerperSerpProvider` (`serper`) and `SerpApiSerpProvider` (`serpapi`). SSRF-safe (no arbitrary user endpoints). |
| **Serper Adapter** | `app/Services/Serp/SerperSerpProvider.php` | Endpoint: `POST https://google.serper.dev/search`, Header: `X-API-KEY`, Payload: `{q, gl, hl, num, location?}`. **Only reads `$response->json('organic')`** (line 76). **`supportsDevice()` returns `false`** (line 36). |
| **Runtime Wrapper** | `app/Services/Serp/ConfiguredSerpProvider.php` | Refuses non-desktop requests on Serper (`error_code = 'unsupported_context'`, line 62). |
| **Choke Point & Quota** | `app/Services/Serp/SerpRequestService.php` | Enforces `hasQuota()`, increments `used_month`/`used_today` under `DB::transaction` + `lockForUpdate()`, tracks `failed_count` & `connection_status`. |
| **Normalizer** | `app/Services/Serp/SerpResultNormalizer.php` | Normalizes URL, position (>=1), stripped `www.` domain, title, snippet, `result_type`. |
| **Domain Classifier** | `app/Services/Serp/SerpDomainClassifier.php` | Matches own website via exact host, `www.`/`m.` stripped apex, and subdomain suffix (`.apex`). Classifies external domains into `domain_group`: `marketplace`, `directory`, `social`, `news`, `government`, `competitor`, `other`. |
| **Snapshot & Persistence** | `app/Services/Serp/SerpSnapshotService.php` | Calls primary provider (optional explicit fallback), persists **all** normalized results into `keyword_serp_results` (not only best own position!), upserts own pages into `keyword_page_appearances`, and computes `compareWeeklyMovement()` strictly within identical `(country, language, device, location, provider)`. |
| **Scheduler** | `routes/console.php:27`, `app/Console/Commands/RunWeeklySerpTrackingCommand.php` | Weekly Monday `04:00` (`--limit=50`), no-op if no provider enabled. |
| **Local DB State** | `serp_provider_configs`, `keyword_serp_snapshots`, `keyword_serp_results` | **`Observed`: `0` rows in `serp_provider_configs`, `0` rows in `keyword_serp_snapshots`, `0` rows in `keyword_serp_results`.** (Production DB state = `Unknown`.) |

### 21.2 Confirmed Root Causes: Why Own Pages Are Rarely Detected & Competitors Appear Inconsistent (`Verified`)

1. **Root Cause 1 — Zero Local SERP Config + Default GSC Sync Omits `["query", "page"]` Dimension (`Verified`):**
   - `KeywordInventoryService::syncForWebsite()` (`app/Services/Keywords/KeywordInventoryService.php:64-68`) searches for a `gsc_sync_runs` row whose `dimension_schema` contains **both** `'query'` and `'page'` to populate `keyword_page_appearances`.
   - Local DB `gsc_sync_runs` (`id=14` `["page"]`, `id=15` `["query"]`) proves standard GSC sync runs `query` and `page` separately — never combined. Result: **`208` keywords in `keyword_inventory_items`, `0` rows in `keyword_page_appearances`**.
2. **Root Cause 2 — Serper Depth Limit Default = Top 20 (`Verified`):**
   - `SerpProviderConfigService::defaultResultsLimit()` (`app/Services/Serp/SerpProviderConfigService.php:61`) clamps default results to `10–30` (default `20`), and `SerperSerpProvider::search()` caps `num` at `50`. Any own article ranking `#21+` will **never** appear in Serper Top-20, recording `best_own_position = null` and `own_pages_count = 0`.
3. **Root Cause 3 — Serper Rejects Non-Desktop Requests & Parses Only `organic` (`Verified`):**
   - `SerperSerpProvider::supportsDevice()` returns `false` (`SerperSerpProvider.php:36`). Requesting `device='mobile'` returns `unsupported_context` (`ConfiguredSerpProvider.php:62`).
   - `SerperSerpProvider::search()` reads ONLY `$response->json('organic')` (`SerperSerpProvider.php:76`); Serper's `ads`, `peopleAlsoAsk`, `localPack`, `topStories`, and `knowledgeGraph` fields are discarded. Therefore `is_sponsored = true` is never populated from Serper.
4. **Root Cause 4 — Category vs `domain_group` Mismatch Between Backend and Blade UI (`Verified`):**
   - In `SerpDomainClassifier::classify()` (`SerpDomainClassifier.php:76-82`), marketplaces (`tokopedia.com`, `shopee.co.id`, etc.), social (`instagram.com`, `youtube.com`), news (`kompas.com`, `detik.com`), and `.go.id` are assigned `domain_group = 'marketplace'|'social'|'news'|'government'`, **but `category` is STILL set to `'competitor'`**.
   - `SerpSnapshotService::persistSnapshotResults()` (line 255) computes `competitors_count` using ONLY `$classified['domain_group'] === 'competitor'`.
   - `KeywordInventoryController::show()` (`KeywordInventoryController.php:265-307`) supports 9 `serp_filter` values (`all`, `own`, `competitors`, `marketplace`, `directory`, `social`, `news`, `government`, `sponsored`) and `include_marketplaces=false` (hiding non-`competitor` domain groups on `serp_filter=competitors`).
   - **HOWEVER**, `resources/views/keyword-inventory/show.blade.php` (lines 318–323 & 342–355) **ONLY renders 3 filter buttons** (`All`, `Own Website`, `Competitors`) — **zero buttons for `marketplace`/`directory`/`social`/`news`/`government`/`sponsored` and zero `Include Marketplaces` toggle** — AND renders a generic `Competitor` badge for every non-own, non-ignored row in `All` tab because it checks `$res->category` instead of `$res->domain_group`!
   - **User-visible effect (`Observed` / `Inferred`):** On `All`, Tokopedia/Kompas/YouTube are badged "Competitor"; clicking `Competitors` suddenly hides them without explanation, making the competitor list look empty or inconsistent with the table rows.
5. **Root Cause 5 — Legacy `UnconfiguredCompetitorProvider` Still Injected (`Verified`):**
   - `KeywordInventoryController` line 39 still injects `CompetitorProviderInterface` (bound to `UnconfiguredCompetitorProvider`), surfacing stale fallback messages in `show.blade.php:236`.

---

## 22. Keyword Inventory

- **Files (`Verified`):** `KeywordInventoryController.php` (649 lines), `KeywordInventoryService.php` (564 lines), `PageComparisonService.php`, models `KeywordInventoryItem`, `KeywordPageAppearance`, `KeywordSerpSnapshot`, `KeywordSerpResult`, `KeywordCompetitor`, `KeywordPageComparison`, views `resources/views/keyword-inventory/*`.
- **Capabilities Verified Working:**
  - Multi-website isolation (`website_id` scoped + `WebsiteAccessService::canAccess()`).
  - Automatic keyword ingestion from GSC `query` runs + internal article `focus_keyword` (`208` items locally `Observed`), rule-based search intent classification (`transactional`, `commercial`, `informational`).
  - Manual keyword creation, category/status editing, AJAX search (`/keyword-inventory/search`), period filtering.
  - Manual SERP snapshot import (`POST /keyword-inventory/{item}/serp/import`) as zero-cost fallback.
  - Own vs Competitor page crawling & comparison (`PageComparisonService`) with optional Gemini AI recommendations and report export.
  - Canonical URL matching in `KeywordPageAppearance::canonicalizeUrl()` (strips `www.`, `m.`, trailing slash, `utm_*`, `fbclid`, `gclid`, `ref`, `srsltid`).
- **Verified Gaps:**
  - Own Pages empty without `["query","page"]` GSC sync or active SERP snapshots (`0` local rows).
  - Hardcoded 500-keyword cap per GSC sync batch (`array_slice($aggregated, 0, 500, true)` in `KeywordInventoryService.php:214`).
  - UI filter/badge mismatch described in Section 21.2.
  - Coexists alongside 3 older keyword/ranking modules (`RankingMonitor` Beta, `KeywordMonitor`, `ArticlePerformance`).

---

## 23. Competitor Intelligence

- **Files (`Verified`):** `CompetitorIntelligenceController.php` (548 lines), `AutonomousCompetitorDiscoveryService.php`, `FreeDiscoveryConfigService.php`, `FreeSearchDiscoveryManager.php`, `SearxngDiscoveryProvider.php`, `DuckDuckGoDiscoveryProvider.php`, `UnifiedCompetitorAnalysisService.php`, jobs `DiscoverCompetitorsJob`, `CrawlCompetitorWebsiteJob`, command `MonitorCompetitorChangesCommand`.
- **How It Works (`Verified`):**
  - Stores competitors as `websites` with `ownership_type = 'competitor'` (enabling full audit/crawler feature parity via `UnifiedCompetitorAnalysisService`).
  - Autonomous discovery uses 100% free sources: self-hosted SearXNG (local setting: `https://searx.securesystem.id`) and DuckDuckGo (`discovery_duckduckgo_enabled = 1`), configurable in Master Admin (`/master-admin/serp-providers/free-discovery`).
  - Weekly HTML diff monitoring (`app:monitor-competitor-changes --max-pages=10`, Monday `04:30`) records changes in `website_change_logs`.
- **Verified Status & Dependencies:**
  - Covered by `AutonomousCompetitorDiscoveryTest` and `CompetitorFeatureParityTest` (passing on mocked HTTP).
  - Local DB currently has `0` competitor websites, `0` `competitor_discovery_runs`, and `0` `website_change_logs` (`Observed`).
  - Live reachability and JSON output of `https://searx.securesystem.id` was **not** probed during this read-only audit (`Unknown`).

---

## 24. AI Integration

- **Files (`Verified`):** `AiSeoAssistantController`, `AiUsageController`, `GeminiSeoAssistantService`, `GeminiClient`, `GeminiPromptBuilder`, `GeminiResponseParser`, `AiInputSanitizer`, `AiConfigurationService`, `AiQuotaService`, `AiUsageService`, models `AiSeoAnalysis`, `AiDailyQuota`, `AiUserQuotaOverride`.
- **Controls (`Verified`):**
  - Controlled by `config('seo.features.ai_assistant', true)` + DB settings (`ai_feature_enabled = 1`, `ai_data_sharing_approved = 1`, `ai_default_daily_credits = 5`, `ai_gemini_model = gemini-2.5-flash`).
  - API key configured via `GEMINI_API_KEY` (`[SET]` locally).
  - Enforces per-user daily quota (`AiQuotaService`) and explicit admin data-sharing approval gate before calling Gemini.
  - Never modifies deterministic SEO Score.
- **Observed Local State:** `ai_seo_analyses = 0` rows (`Observed`); live Gemini API call not executed in this read-only audit (`Unknown` for live quota/billing).

---

## 25. Master Admin

- **Architecture (`Verified`):** Dedicated layout (`layouts/master-admin.blade.php`), `/master-admin/*` prefix (`75` routes), guarded by `EnsureMasterAdmin` (`is_master_admin = true`), separated visually and structurally from Customer Workspace.
- **Capabilities Present (`Verified`):**
  - Platform dashboard, Companies CRUD & plan/add-on assignment, Manual payment verification, Verification & domain disputes, Plans & Add-ons CRUD, Internal Workspace provisioning & Account Recovery, Controlled Support Mode (read-only by default via `EnforceSupportSessionReadOnly`), Customer Leads CRM, Support Tickets queue (with internal notes hidden from customers), Trial & IP Anti-Abuse console, Email/Google/SERP/Free-Discovery configuration, Platform audit operational settings, System Health, Cross-tenant Directory, Audit Logs.
- **Verified Gaps:**
  1. **Controller Bloat:** `MasterAdminController.php` is **1,302 lines** handling too many unrelated concerns.
  2. **Incomplete Sub-Role RBAC:** `hasPlatformCapability()` is enforced ONLY in `MasterAdminOperationsController.php` (`tickets`, `leads`, `abuse`, `trial-settings`). All routes in `MasterAdminController`, `MasterAdminDisputeController`, `MasterAdminInternalWorkspaceController`, and `MasterAdminSerpProviderController` allow any `is_master_admin=true` user regardless of `platform_role`.
  3. **Incomplete Mobile Navigation:** `layouts/master-admin.blade.php` (`maMobileMoreSheet`) omits 5 menus that exist on desktop: `Customer Leads`, `Support Tickets`, `Trial & IP Anti-Abuse`, `Google Integration`, and `SERP Providers`.
  4. **Legacy Admin Overlap:** Legacy `role:admin` workspace routes (`/admin/subscriptions`, `/admin/data-management`, `/users`, `/operations`, `/settings`) duplicate Master Admin responsibilities.

---

## 26. Infrastructure and Deployment

### 26.1 Local Environment (`.env` Audit — Keys Only, Zero Values Printed) (`Verified`)

| Category | Variable(s) | Status | Assessment |
|---|---|---|---|
| **App** | `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`, `APP_TIMEZONE`, `APP_LOCALE` | `[SET]` | Present for local dev |
| **Database** | `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` (`[SET]`); `DB_PASSWORD` (`[EMPTY]`) | Local Laragon MySQL | Suitable for local only; production requires strong password |
| **Session/Cache/Queue** | `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION`, `FILESYSTEM_DISK`, `SESSION_HTTP_ONLY`, `SESSION_SAME_SITE` | `[SET]` | Database-backed locally; `SESSION_SECURE_COOKIE` not set in local `.env` |
| **Mail** | `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | `[SET]` | Live SMTP deliverability = `Unknown` |
| **Integrations** | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`, `GEMINI_API_KEY`, `WP_REST_USERNAME`, `WP_REST_APP_PASSWORD`, `WP_YOAST_FOCUS_FIELD` | `[SET]` | Local dev keys present; production `.env` = `Unknown` |
| **SEO / Crawler** | `SEO_DEMO_MODE`, `SEO_CRAWL_*`, `SEO_CRAWLER_USER_AGENT` (`[SET]`); `SEO_COMPANY_NAME`, `SEO_ALLOWED_HOSTS`, `SEO_SITEMAP_URL` (`[EMPTY]`) | Fallback to DB `application_settings` | DB `application_settings` holds `allowed_hosts` & `sitemap_url` |
| **Missing in Local `.env`** | `TRUSTED_PROXIES`, `SECURITY_HSTS_ENABLED`, `SEO_FEATURE_*`, `SEARXNG_BASE_URL` | Defaults from `config/seo.php` & DB | Normal for local HTTP dev |

### 26.2 Runtime, Queue, Scheduler, Deployment & Backup Audit

| Area | Local Status | Production Status (`seo.securesystem.id`) | Evidence |
|---|---|---|---|
| **Runtime & Web Server** | PHP `8.3.16`, Node `v24.21.0`, Laragon Windows (`Verified`) | Documented as cPanel/DomaiNesia (`~/apps/seo-tracker`, `/opt/alt/php83/usr/bin/php`) or VPS Nginx (`Claimed` — live state `Unknown`) | `docs/DEPLOYMENT_SEO_SECURESYSTEM.md` |
| **Database** | MySQL `8.4.3`, `seo_tracker`, 66 tables, 42 migrations ran (`Verified`) | Remote MySQL `securesy_seotracker` (`Claimed` — live schema sync `Unknown`) | `migrate:status` |
| **Queue Worker** | `jobs = 0`, `failed_jobs = 0`, `background_job_runs = 1` (`Observed`). No persistent Windows service verified running (`Unknown`). | `Unknown` — cPanel shared hosting typically requires periodic cron `queue:work --stop-when-empty` rather than Supervisor | `docs/DEPLOYMENT_SEO_SECURESYSTEM.md` |
| **Scheduler (`schedule:run`)** | 5 commands registered in `routes/console.php` (`Verified`); local cron not active on Windows (`Inferred`) | `Unknown` — depends on cPanel cron job configured on hosting | `routes/console.php` |
| **SSL / HTTPS** | Local HTTP | `Unknown` (not probed) | `AddSecurityHeaders.php` |
| **Backup & Restore** | **No automated DB/storage backup script or restore test exists in repository** (`Verified`) | `Unknown` | Filesystem audit |
| **Deployment Method** | Manual `git pull` + `composer install` + prebuilt `public/build.zip` (`Observed` untracked `public/build.zip` because cPanel lacked `node`) | Manual SSH/cPanel (`Claimed`) — no CI/CD workflow (`.github/workflows` absent) (`Verified`) | Repo audit |

---

## 27. UI/UX Audit

Objective assessment based on direct Blade/CSS inspection (`Verified`) and prior headless Chrome viewport audit evidence recorded in scratch QA artifacts (`Observed` / `Claimed`: `49/49` viewport checks across desktop/tablet/mobile with 0 horizontal overflow on tested core routes).

| Page / Area | Issue | Severity | Component | Evidence |
|---|---|---|---|---|
| **Keyword Inventory Detail (`/keyword-inventory/{id}`)** | Backend supports 9 `serp_filter` tabs (`marketplace`, `directory`, `social`, `news`, `government`, `sponsored`) and `include_marketplaces`, but UI only renders 3 buttons (`All`, `Own Website`, `Competitors`) and labels all non-own domains as `Competitor` in `All` tab. | **High** | `resources/views/keyword-inventory/show.blade.php:318-355` vs `KeywordInventoryController.php:265-307` | `Verified` |
| **Master Admin Mobile Nav** | Mobile bottom sheet (`maMobileMoreSheet`) omits 5 desktop Master Admin menus: `Customer Leads`, `Support Tickets`, `Trial & IP Anti-Abuse`, `Google Integration`, and `SERP Providers`. | **High** | `resources/views/layouts/master-admin.blade.php:313-346` | `Verified` |
| **Workspace Mobile Nav** | Mobile `Menu Lainnya` sheet (`nbMobileMoreSheet`) omits `Support Tickets` (`/support-tickets`), which exists in desktop sidebar. | **Medium** | `resources/views/partials/mobile-nav.blade.php:185-330` vs `partials/sidebar.blade.php:123` | `Verified` |
| **Workspace Navigation & IA Complexity** | Legacy `role:admin` users see 8 legacy admin items inside `Team & Settings` (`User Management`, `Google Connection`, `Settings`, `System Health`, `Operations`, `Data Management`, `Subscriptions`, `AI Admin`) PLUS a `Master Admin Panel` button, creating duplicate admin entry points. | **Medium** | `resources/views/partials/sidebar.blade.php:108-124,200-205` | `Verified` |
| **Search Intelligence Menu Overlap** | `Keyword Inventory` and `Rank Tracking (BETA)` sit side-by-side even though `Rank Tracking` uses an unconfigured stub provider (`UnconfiguredRankingProvider`), confusing users about which rank tool works. | **Medium** | `resources/views/partials/sidebar.blade.php:85-99`, `AppServiceProvider.php:58` | `Verified` |
| **Desktop / Laptop 100% / Tablet / Mobile Visual QA (All 119 Views)** | Only a subset of routes (landing, register, dashboard, master-admin tickets/leads/abuse) had prior browser screenshots (`Observed`). All remaining ~100 views (especially dense tables in `competitors`, `audits`, `master-admin/companies`, `master-admin/plans`) were not live-browser audited across all 4 breakpoints in this read-only session. | **Informational** | Global Blade views | `Unknown` for untested views |

---

## 28. Performance and Scalability

- **Verified Positive Patterns (`Verified`):**
  - On-demand article auditing is asynchronous (`RunSeoAuditJob`), deduplicated atomically via `Cache::lock`, and bounded by global & per-workspace concurrency caps.
  - `articles` and `keyword_page_appearances` index SHA-256 URL hashes (`CHAR(64)`) instead of 2048-char strings.
  - `KeywordInventoryController` and `UserController` paginate results (15–20 per page).
- **Verified / Inferred Bottlenecks:**
  1. **Inline Seeder on HTTP Requests (`Verified`):** `OnboardingController::index()` and `selectPlan()` execute `app(SaasCatalogSeeder::class)->run()` on every page load/POST (`OnboardingController.php:38,131`).
  2. **Heavy View Composer Overhead (`Verified`):** `AppServiceProvider.php:105-190` executes 4 View Composers querying `TenantContextService`, `CompanyEntitlementService::resolveForCompany()`, `usageSummary()` (5 count/sum queries), `WebsiteAccessService`, `DashboardSummaryService::getTopbarGscStatus()`, `MaintenanceModeService`, and `RankingBetaSettingsService` across layout partials on every authenticated request.
  3. **Single-DB Contention (`Inferred`):** `SESSION_DRIVER`, `CACHE_STORE`, and `QUEUE_CONNECTION` all share MySQL; no Redis configured.
  4. **Unbounded Sync Reads (`Verified`):** `KeywordInventoryService::syncForWebsite()` loads entire `GscPerformanceRow` collections (`->get()`) into PHP memory (`KeywordInventoryService.php:85,155`) instead of chunking/SQL aggregation, and slices at 500 keywords (`line 214`).
  5. **WordPress Yoast Sync Latency (`Claimed` / `Inferred`):** Known prior user complaint regarding slow sequential HTTP/REST calls across many articles.

---

## 29. Known Issues (Categorized Factually)

### Technical Issues (`Verified`)
- `OnboardingController` runs `SaasCatalogSeeder::run()` during live HTTP GET/POST requests.
- `MasterAdminController` (1,302L), `WebsiteConnectionController` (754L), `KeywordInventoryController` (649L), and `CompetitorIntelligenceController` (548L) are monolithic controllers.
- `AppServiceProvider` executes heavy uncached DB queries in 4 View Composers on every page render (including `usageSummary()` counting articles/audits/memberships/websites).
- 6 local commits on `feat/saas-maturity-overhaul` are unpushed and diverged from `origin/main` (`d05eb48`); untracked `public/build.zip` sits in working tree.
- No CI/CD pipeline (`.github/workflows` absent) and no JS/browser E2E test suite.

### Security Issues (`Verified`)
- **47 security advisories across 13 Composer packages** (`laravel/framework 13.45.0`, `symfony/http-foundation`, `masterminds/html5`, `guzzlehttp/guzzle`, etc.).
- Legacy `role:admin` route group (`/users`, `/admin/data-management/reset`, `/admin/subscriptions`, `/operations`, `/settings`) lacks `company_id` tenant scoping and `is_master_admin` gating.
- `MasterAdminController`, `MasterAdminDisputeController`, `MasterAdminInternalWorkspaceController`, and `MasterAdminSerpProviderController` do not enforce `hasPlatformCapability()` for sub-roles (`support_agent`, `billing_support`, `technical_support`).
- `RegisteredUserController::store()` allows bypassing mandatory `phone_number` validation (and phone-reuse anti-abuse scoring) by omitting client-controlled `phone_field_present`.
- No 2FA/MFA for Master Admin; CSP uses `'unsafe-inline'` for `style-src`; no payment webhook signature verification exists yet.

### Product Issues (`Verified`)
- Four overlapping keyword/ranking modules (`KeywordInventory`, `RankingMonitor` Beta, `KeywordMonitor`, `ArticlePerformance`).
- Three overlapping GSC connection flows (`/google/connection`, `/websites/{website}`, `/websites/{website}/google/wizard`).
- Two overlapping subscription/entitlement systems (`SubscriptionEntitlementService` vs `CompanyEntitlementService`).
- `Ranking Monitor (BETA)` is visible in the main sidebar despite being wired to `UnconfiguredRankingProvider`.
- Role dualism between `users.role` (self-registered users default to `UserRole::Management`) and `company_memberships.role` (`CompanyRole::CompanyAdmin`).

### Business Issues (`Verified`)
- Automated billing/checkout is not implemented (`NullPaymentGateway`); upgrades require manual Master Admin invoice/payment verification.
- All 4 commercial plans (`starter`, `growth`, `business`, `enterprise`) and all 8 add-ons are in `draft` status with `price_amount = 0`.
- Data drift in seeded `free_trial` plan (`max_articles = 300`, `duration_days = 14`, `trial_days = 7`) vs code defaults (`10` articles, `7` days) until Master Admin explicitly saves `/master-admin/trial-settings`.
- Phone SMS/WhatsApp verification (`phone_verified_at`) is unimplemented.

### UX Issues (`Verified`)
- `keyword-inventory/show.blade.php` omits 6 backend-supported SERP filter buttons (`marketplace`, `directory`, `social`, `news`, `government`, `sponsored`) and `Include Marketplaces` toggle, and mislabels non-own `domain_group` rows as `Competitor` in `All` tab.
- Master Admin mobile bottom sheet omits 5 desktop menus (`Customer Leads`, `Support Tickets`, `Trial & IP Anti-Abuse`, `Google Integration`, `SERP Providers`).
- Workspace mobile `More` sheet omits `Support Tickets`.
- Admin sidebar exposes redundant legacy Admin items alongside the `Master Admin Panel` link.

### Integration Issues (`Verified` / `Unknown`)
- **GSC:** Default sync runs `["query"]` and `["page"]` separately (never `["query", "page"]`), resulting in `0` `keyword_page_appearances` rows from GSC.
- **SERP / Serper:** `0` rows in local `serp_provider_configs`; Serper rejects `mobile` device context, parses only `organic` array (ignores ads/SERP features), and defaults to Top-20 depth.
- **Email / OTP:** Live Gmail delivery depends on external SMTP/Resend/Brevo configuration (`Unknown` in production); in `log` mode OTP cannot reach external inboxes.
- **SearXNG / Gemini:** External runtime availability/billing quota = `Unknown`.
- **Payment Gateway:** Not integrated (`NullPaymentGateway`).

---

## 30. Outstanding Integrations

| Integration | Current State | Evidence |
|---|---|---|
| **Payment Gateway (Midtrans / Xendit / Stripe)** | `Not Implemented` — only `PaymentGatewayInterface` + `NullPaymentGateway` | `Verified` — `AppServiceProvider.php:60` |
| **Live SERP Provider Configuration (Serper / SerpAPI)** | Adapter built, `0` providers configured in local DB (prod `Unknown`) | `Verified` — `serp_provider_configs` |
| **GSC Combined `["query", "page"]` Sync** | `Missing` from standard sync runs | `Verified` — `gsc_sync_runs` |
| **Transactional Email (Production SMTP / Resend / Brevo)** | Code ready; live production deliverability `Unknown` | `Verified` / `Unknown` |
| **SMS / WhatsApp Phone OTP** | `Not Implemented` (`users.phone_verified_at` unused) | `Verified` — `users` schema |
| **Automated Backup & Off-site Storage** | `Not Implemented` in repo | `Verified` |
| **Error Monitoring / APM (Sentry / Bugsnag / Prometheus)** | `Not Implemented` | `Verified` — `composer.json` |

---

## 31. Technical Debt

1. **Legacy Module Coexistence (`Verified`):** Dead/redundant code paths for `KeywordMonitor*`, `ArticlePerformance*`, `RankingMonitor*` (`UnconfiguredRankingProvider`), `UnconfiguredCompetitorProvider`, `AdminSubscriptionController` / `SubscriptionEntitlementService`, and single-tenant `role:admin` tools inflate maintenance burden to 262 routes & 66 tables.
2. **Oversized Controllers (`Verified`):** `MasterAdminController` (1,302L), `WebsiteConnectionController` (754L), `KeywordInventoryController` (649L), `CompetitorIntelligenceController` (548L) need decomposition into focused controllers/actions.
3. **Inline Seeding in Controller (`Verified`):** `OnboardingController` running `SaasCatalogSeeder` on HTTP requests.
4. **47 Stale Composer Security Advisories (`Verified`):** `composer.lock` lagging security patches.
5. **19 Unpruned Local Git Branches + Untracked `public/build.zip` + Stash (`Verified`):** Branch hygiene debt.
6. **Documentation Drift (`Verified`):** 75 files in `docs/` span 4 different eras (Internship MVP `00`–`20`, `OVERHAUL/`, `MATURITY_AUDIT/`, `DECISIONS.md` DEC-006 stating "no public registration" which was later reversed by commercial SaaS registration).

---

## 32. Existing Decisions

Extracted verbatim from `docs/DECISIONS.md` and `docs/ARCHITECTURE/ADR/` (`Verified`):

| ID | Decision Summary | Current Alignment |
|---|---|---|
| **DEC-001** | PHP `8.3.16` local baseline (`>= 8.3` for Laravel 13) | Aligned (`Verified`) |
| **DEC-003** | `CHAR(64)` SHA-256 hash columns (`normalized_url_hash`, `property_hash`) to satisfy MySQL InnoDB key limits | Aligned (`Verified`) |
| **DEC-004** | Dedicated `AuditStatus::Blocked` (`ROBOTS_BLOCKED`) distinct from network `Failed` | Aligned (`Verified`) |
| **DEC-005** | `DELETE /articles/{article}` restricted to `admin` via `ArticlePolicy` | Aligned (`Verified`) |
| **DEC-006** | Internal-only auth **without public registration** (Dec 7, 2026) | **Superseded / Contradicted** by commercial self-serve `/register` added later (`Verified`) |
| **DEC-007** | Self-hosted `Plus Jakarta Sans` via `@fontsource/plus-jakarta-sans` | Aligned (`Verified`) |
| **DEC-008** | PHPUnit isolated on SQLite `:memory:` (`phpunit.xml`), never touching MySQL `seo_tracker` | Aligned (`Verified`) |
| **DEC-009** | Direct Laravel HTTP Client (Guzzle) for Google OAuth & GSC API (no `google/apiclient`) | Aligned (`Verified`) |
| **DEC-010** | DomPDF (`isRemoteEnabled=false`) + PhpSpreadsheet with OWASP `SpreadsheetCellSanitizer` | Aligned (`Verified`) |
| **ADR-001** | Retain Laravel 13 + Blade + Bootstrap 5 Modular Monolith (no React/microservices rewrite) | Active (`Verified`) |
| **ADR-002** | Single deployable Modular Monolith with hard backend boundary between Customer Workspace and Master Admin | **Partially Enforced** — violated by legacy `role:admin` & missing `hasPlatformCapability` in `MasterAdminController` (`Verified`) |
| **ADR-003** | Database-driven Subscription, 7-day trial default, 10 canonical articles, 7d grace, 30d purge with `plan_snapshot` | **Partially Drifted** in local seeded DB (`free_trial.max_articles=300`, `duration_days=14`) (`Verified`) |

---

## 33. Pending Decisions (For Independent Evaluation)

These require explicit product/architecture choices before any full revision (listed factually without prescribing implementation):

1. **Product Scope Consolidation:** Keep as full multi-tenant commercial SaaS or prune back to a lean internal/agency product? Which legacy modules (`KeywordMonitor`, `ArticlePerformance`, `RankingMonitor` Beta, `/admin/subscriptions`, `/google/connection`) should be retired?
2. **Role & Tenancy Model Cleanup:** Unify `users.role` vs `company_memberships.role` vs `is_master_admin`/`platform_role`, and decide fate of legacy `role:admin` routes.
3. **SERP Strategy:** Standardize on Serper (accepting desktop-only + Top-20/50 organic-only limits) vs SerpAPI/multi-provider, and decide whether GSC sync must include `["query", "page"]`.
4. **Commercialization Trigger:** Choose target payment gateway (Midtrans/Xendit/Stripe), final IDR/USD pricing tiers, and whether SMS/WhatsApp OTP verification is required at signup.
5. **Infrastructure Tier:** Stay on cPanel shared hosting (cron-driven queue, no Node on server, DB cache/queue) vs move to VPS with Supervisor + Redis + automated encrypted backups + CI/CD.
6. **Git Synchronization:** Decide whether to merge/push the 6 unpushed commits on `feat/saas-maturity-overhaul` or treat `origin/main` (`d05eb48`) as revision baseline.

---

## 34. Testing Evidence

All test & audit commands below were executed strictly read-only during this audit (`phpunit.xml` uses `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `CACHE_STORE=array`, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=array` — zero mutation to MySQL `seo_tracker` or repo files).

| Check | Exact Command Executed | Result | Evidence Tag |
|---|---|---|---|
| **Full Automated Test Suite** | `C:\laragon\bin\php\php-8.3.16-Win32-vs16-x64\php.exe artisan test --compact` | **`285 passed (3693 assertions)`**, `0 failed`, duration `51.01s`, exit code `0` | `Verified` |
| **Code Style Lint** | `C:\laragon\bin\php\php-8.3.16-Win32-vs16-x64\php.exe vendor/bin/pint --test` | `{"tool":"pint","result":"passed"}`, exit code `0` | `Verified` |
| **Composer Security Audit** | `composer audit --no-interaction --format=summary` | **`Found 47 security vulnerability advisories affecting 13 packages`** | `Verified` |
| **NPM Production Audit** | `npm audit --omit=dev` | **`found 0 vulnerabilities`** | `Verified` |
| **Migration Integrity (Local MySQL)** | `php artisan migrate:status` | **`42 / 42` migrations `Ran`** across batches 1–7 | `Verified` |
| **Live External API / Production E2E / DAST** | Not executed (prohibited by read-only & no-paid-API rules) | `Unknown` | `Unknown` |

---

## 35. Overall Maturity Assessment

| Dimension | Score (1–5) | Honest Assessment (`Verified` / `Unknown`) |
|---|---|---|
| **Core SEO Audit & Crawler Engine** | **4.2 / 5** | SSRF-hardened crawler, 18 deterministic rules, atomic on-demand deduplication, immutable snapshots, well-tested (`Verified`). |
| **Codebase Cohesion & Maintainability** | **2.4 / 5** | Bloated controllers (up to 1,302L), 4 overlapping keyword modules, 3 GSC flows, 2 subscription systems, inline seeder in controller (`Verified`). |
| **Security & Multi-Tenant Isolation** | **2.5 / 5** | Strong SSRF/CSP/headers/formula-sanitization, **pulled down** by 47 Composer advisories, unscoped legacy `role:admin` routes, missing `hasPlatformCapability` in `MasterAdminController`, and `phone_field_present` bypass (`Verified`). |
| **SERP & Keyword Inventory Accuracy** | **2.6 / 5** | Solid backend classifier/snapshot schema, **undermined** by missing GSC `["query","page"]` sync, 0 local SERP config, Serper desktop/organic-only limits, and broken/missing UI filters & badges (`Verified`). |
| **Commercial SaaS & Billing Readiness** | **2.3 / 5** | Dynamic DB plans/add-ons and safe trial purge exist, **but** `NullPaymentGateway`, all paid plans/add-ons in `draft` at price `0`, seeded trial drift (`300` vs `10` articles), no SMS OTP (`Verified`). |
| **UI / UX Consistency** | **3.0 / 5** | Cohesive Neobrutalism components and clean layout shell, **weakened** by navigation overlap, missing mobile nav items, and SERP UI/backend mismatch (`Verified`). |
| **DevOps, Observability & DR** | **2.0 / 5** | Good deployment guide, **but** no CI/CD, no automated backup/restore script, no APM/error tracking, and live production cron/queue/SSL state is `Unknown` (`Verified` / `Unknown`). |
| **Automated Test Coverage (Backend)** | **4.0 / 5** | `285 passed (3,693 assertions)` on SQLite in-memory; lacks MySQL-live integration CI and browser E2E suite (`Verified`). |

**Overall Verdict:** SEO TRACKER has a **strong, genuinely working core SEO Audit / Crawling / Reporting engine**, but its **rapid expansion into a multi-tenant commercial SaaS introduced severe structural overlap, unfinished integrations, security/RBAC seams, and SERP/GSC data-pipeline gaps** that warrant deliberate architectural consolidation before commercial launch.

---

## Appendix A — Important Source Files

- Bootstrap & Routing: `bootstrap/app.php`, `routes/web.php`, `routes/console.php`, `app/Providers/AppServiceProvider.php`, `config/seo.php`
- Largest Controllers: `app/Http/Controllers/MasterAdminController.php` (1,302L), `WebsiteConnectionController.php` (754L), `KeywordInventoryController.php` (649L), `CompetitorIntelligenceController.php` (548L), `ArticleController.php` (457L), `CompanyWorkspaceController.php` (367L), `RankingMonitorController.php` (366L), `GoogleConnectionController.php` (363L), `Auth/RegisteredUserController.php` (299L), `MasterAdminInternalWorkspaceController.php` (275L), `MasterAdminOperationsController.php` (258L), `OnboardingController.php` (242L)
- Key Middleware: `AddSecurityHeaders.php`, `EnforceMaintenanceMode.php`, `EnforceSupportSessionReadOnly.php`, `EnsureCompanyAdmin.php`, `EnsureFeatureEnabled.php`, `EnsureMasterAdmin.php`, `EnsureRankingBetaEnabled.php`, `EnsureUserHasRole.php`, `EnsureUserIsActive.php`
- Key Policies: `ActivityLogPolicy.php`, `AiSeoAnalysisPolicy.php`, `ApplicationSettingPolicy.php`, `ArticlePolicy.php`, `AuditPolicy.php`, `GscConnectionPolicy.php`, `ManagedKeywordPolicy.php`, `SeoIssuePolicy.php`, `UserPolicy.php`
- Key Layouts & Navigation: `resources/views/layouts/app.blade.php`, `resources/views/layouts/master-admin.blade.php`, `resources/views/partials/sidebar.blade.php`, `resources/views/partials/mobile-nav.blade.php`, `resources/views/keyword-inventory/show.blade.php`

## Appendix B — Main Route Groups (262 Total Routes)

| Prefix / Area | Count | Guard / Middleware |
|---|---|---|
| `/master-admin/*` | 75 | `auth`, `active`, `master-admin` |
| `/websites/*` | 22 | `auth`, `active` (+ controller `WebsiteAccessService`) |
| `/articles/*` | 17 | `auth`, `active` (+ `ArticlePolicy`) |
| `/keyword-inventory/*` | 16 | `auth`, `active` (+ `WebsiteAccessService`) |
| `/google/*` | 12 | `auth`, `active` (+ `role:admin` for `/google/connection`, `service-account`, `properties`, `test`, `disconnect`) |
| `/company/*` | 12 | `auth`, `active`, `company-admin` (except `/company/switch`) |
| `/competitors/*` | 11 | `auth`, `active` |
| `/ranking-monitor/*` | 7 | `auth`, `active`, `ranking-beta` |
| `/admin/*` | 7 | `auth`, `active`, `role:admin` |
| `/users/*` | 6 | `auth`, `active`, `role:admin` |
| `/forgot-password*` | 6 | `guest` |
| `/support-tickets/*`, `/onboarding/*`, `/ai-usage/*`, `/settings/*`, `/audits/*`, `/keywords/*`, `/article-performance/*`, `/seo-issues/*`, `/operations/*`, `/profile/*`, `/reports/*`, `/wizard-drafts/*`, `/ai-seo-assistant/*`, `/verify-email-otp/*`, `/register`, `/login`, `/invitations/*`, `/up` | 71 | Respective route middleware |

## Appendix C — Important Database Tables (66 Total Tables)

- **Tenancy & Auth:** `companies`, `company_memberships`, `company_invitations`, `company_verification_claims`, `company_claim_audit_logs`, `users`, `sessions`, `password_reset_tokens`, `email_otps`, `email_delivery_logs`, `account_recovery_requests`, `support_sessions`
- **Websites & SEO:** `websites`, `website_user`, `articles`, `audits`, `audit_checks`, `seo_issues`, `seo_issue_histories`, `seo_improvement_logs`, `website_change_logs`
- **GSC:** `gsc_connections`, `gsc_sync_runs`, `gsc_performance_rows`
- **Keyword & SERP (Active):** `keyword_inventory_items`, `keyword_page_appearances`, `keyword_serp_snapshots`, `keyword_serp_results`, `keyword_competitors`, `keyword_page_comparisons`, `serp_provider_configs`, `competitor_discovery_runs`
- **Keyword & SERP (Legacy/Beta):** `keyword_daily_metrics`, `keyword_page_metrics`, `keyword_sync_histories`, `keyword_tracking_configurations`, `managed_keywords`, `manual_serp_result_urls`, `serp_rank_snapshots`, `serp_sync_histories`
- **AI:** `ai_seo_analyses`, `ai_daily_quotas`, `ai_user_quota_overrides`
- **SaaS Billing, CRM & Support:** `subscription_plans`, `subscriptions`, `subscription_histories`, `add_ons`, `company_add_ons`, `invoices`, `payments`, `usage_records`, `customer_leads`, `support_tickets`, `support_ticket_messages`, `trial_abuse_events`, `ip_abuse_policies`
- **Infrastructure & Ops:** `application_settings`, `activity_logs`, `background_job_runs`, `wizard_drafts`, `jobs`, `job_batches`, `failed_jobs`, `cache`, `cache_locks`, `migrations`

## Appendix D — Main Services (152 Total Service Classes)

- **SEO & Crawling:** `SeoAuditService`, `OnDemandArticleAuditService`, `AuditOperationalConfigService`, `AuditComparisonService`, `SeoIssueService`, `SeoImprovementTrackingService`, `NativeSeoIntelligenceService`, `SafeHttpFetcher`, `DestinationValidator`, `IpSafetyClassifier`, `RobotsPolicyService`, `HtmlDocumentParser`, `RuleRegistry` (18 rules), `SeoScoringService`
- **SERP & Discovery:** `SerpSnapshotService`, `SerpRequestService`, `SerpProviderManager`, `SerpProviderRegistry`, `SerpProviderConfigService`, `SerpCredentialManager`, `SerpDomainClassifier`, `SerpResultNormalizer`, `SerperSerpProvider`, `SerpApiSerpProvider`, `AutonomousCompetitorDiscoveryService`, `FreeDiscoveryConfigService`, `FreeSearchDiscoveryManager`, `SearxngDiscoveryProvider`, `DuckDuckGoDiscoveryProvider`, `UnifiedCompetitorAnalysisService`
- **Keywords & GSC & WP:** `KeywordInventoryService`, `PageComparisonService`, `GoogleOAuthService`, `GoogleServiceAccountService`, `GscSyncService`, `GscPerformanceQueryService`, `GscCsvImportService`, `WordPressPostSyncService`, `YoastFocusKeyphraseResolver`, `ArticleTitleResolver`, `SitemapImporter`
- **SaaS, Security & Email:** `CompanyEntitlementService`, `SubscriptionEntitlementService` (legacy), `SubscriptionSettingsService`, `TrialLifecycleService`, `NullPaymentGateway`, `TrialAbuseService`, `PhoneNumberNormalizer`, `CompanyIdentityProtectionService`, `TenantContextService`, `InternalWorkspaceService`, `EmailOtpService`, `TransactionalEmailService`, `EmailProviderConfigService`
- **AI & Reporting:** `GeminiSeoAssistantService`, `GeminiClient`, `AiQuotaService`, `AiUsageService`, `ReportDataService`, `PdfReportExporter`, `ExcelReportExporter`, `SpreadsheetCellSanitizer`, `ActivityLogger`, `SystemHealthService`

## Appendix E — Important Background Jobs (8 Jobs in `app/Jobs/`)

1. `RunSeoAuditJob.php` — Executes crawled SEO audit snapshot
2. `SyncGscPerformanceJob.php` — Pulls Google Search Console analytics rows
3. `ImportSitemapJob.php` — Imports article URLs from XML sitemaps
4. `SyncWordPressPostsJob.php` — Syncs WordPress posts via REST API
5. `CrawlCompetitorWebsiteJob.php` — Crawls competitor pages for parity/monitoring
6. `DiscoverCompetitorsJob.php` — Runs autonomous SearXNG/DuckDuckGo competitor discovery
7. `CheckKeywordRankingJob.php` — Legacy Ranking Monitor Beta check job
8. `SyncKeywordMonitorJob.php` — Legacy Keyword Monitor GSC sync job

## Appendix F — Scheduled & Operational Artisan Commands (12 Commands in `app/Console/Commands/`)

- **Scheduled (`routes/console.php`):**
  1. `app:process-trial-lifecycle` (`ProcessTrialLifecycleCommand`) — Daily `01:30`
  2. `app:dispatch-gsc-sync` (`DispatchScheduledGscSyncCommand`) — Daily `02:30`
  3. `app:dispatch-keyword-monitor-sync` (`DispatchKeywordMonitorSyncCommand`) — Weekly Mon `03:00` (only if `seo.features.keyword_monitor=true`)
  4. `app:run-weekly-serp-tracking --limit=50` (`RunWeeklySerpTrackingCommand`) — Weekly Mon `04:00`
  5. `app:monitor-competitor-changes --max-pages=10` (`MonitorCompetitorChangesCommand`) — Weekly Mon `04:30`
- **Operational / Manual:**
  6. `BackfillArticleTitlesCommand`
  7. `BackfillCompanyTenancyCommand`
  8. `BackfillDefaultWebsiteCommand`
  9. `CreateUserCommand`
  10. `DeploymentReadinessCheckCommand`
  11. `SyncWordPressPostsCommand`
  12. `SyncYoastFocusKeywordsCommand`

## Appendix G — Existing Automated Tests (70 Files: 57 Feature + 13 Unit)

- **Feature (57):** `AdminDataManagementResetTest`, `AdminManagementTest`, `AiSeoAssistantAndCreditsTest`, `ArticleAjaxSearchTest`, `ArticleManagementTest`, `ArticlePerformanceTest`, `ArticleTitleResolutionTest`, `Auth/AuthenticationTest`, `AuthorizationPolicyTest`, `AutonomousCompetitorDiscoveryTest`, `CompanyIdentityProtectionTest`, `CompetitorFeatureParityTest`, `DatabaseSchemaTest`, `EmailDeliveryIntegrationTest`, `EmailOtpAuthTest`, `ExampleTest`, `FoundationTest`, `GenericWebsiteConnectorTest`, `GlobalPeriodFilterTest`, `GoogleOAuthConnectionTest`, `GrandOverhaulVerificationTest`, `GscSyncAndPerformanceTest`, `InternshipReportScopeTest`, `KeywordInventoryTest`, `KeywordMonitorTest`, `MaintenanceModeTest`, `MasterAdminAndCompanyAdminTest`, `MasterAdminInternalWorkspaceAndPlansTest`, `OnDemandArticleAuditTest`, `OneClickGoogleOAuthConnectionTest`, `OptionalYoastIntegrationTest`, `ProductRestructuringAndNativeSeoTest`, `QueueLoadingFeedbackTest`, `QueueProcessingTest`, `RankingMonitorBetaTest`, `ReportingAndOperationsTest`, `ReportPeriodsTest`, `ResponsiveMonitoringUiTest`, `Revision2UxAndAdminSeparationTest`, `SaasMaturityOverhaulTest`, `SaasMultiTenancyIsolationTest`, `SaasSubscriptionAddOnOnboardingTest`, `SafeHttpCrawlerTest`, `SecurityHardeningTest`, `SeoAuditFlowTest`, `SeoCheckerExplanationTest`, `SeoIssuesAndComparisonTest`, `SerpProviderArchitectureTest`, `SimpleGscConnectionAndKeywordAutomationTest`, `StaffManagementNavigationTest`, `StepByStepWizardAndNavigationTest`, `SubscriptionFoundationTest`, `UiShellTest`, `UnifiedWizardAndKeywordCompetitorTest`, `WebsiteConnectionsTest`, `WordPressPostOnlySourceTest`, `YoastFocusKeyphraseIntegrationTest`.
- **Unit (13):** `AiServicesUnitTest`, `DomainEnumsTest`, `ExampleTest`, `HeadingHierarchyDetectionTest`, `HtmlDocumentParserTest`, `IpSafetyClassifierTest`, `KeywordRankingFormatterTest`, `PeriodRangeServiceTest`, `RobotsPolicyTest`, `SeoRuleEngineTest`, `SerpUrlMatcherTest`, `UrlAndSitemapTest`, `UserRoleTest`.
