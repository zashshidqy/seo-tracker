# SEO TRACKER V2 — Testing Strategy

## Automated Test Layers
- **PHPUnit Feature & Unit Suite (`73` test files):** Runs on isolated SQLite `:memory:` (`phpunit.xml`, DEC-008) — never mutates MySQL `seo_tracker`.
- **New V2 Regression Suites Added:**
  - `tests/Feature/V2SecurityAndMfaTest.php` — legacy global route lockout, granular `platform_role` RBAC matrix, mandatory phone validation without client flag, full RFC 6238 TOTP MFA + recovery codes lifecycle.
  - `tests/Feature/V2SearchIntelligenceConsolidationTest.php` — `GscDimensionPreset::QueryPagePerformance`, chunked GSC query+page -> `keyword_page_appearances` Own Pages mapping, SERP UI `domain_group` badges & `Include Marketplaces` filter toggle.
  - `tests/Feature/V2NavigationAndDesignSystemTest.php` — workspace mobile nav `Support Tickets` parity, Master Admin mobile sheet parity, capability-filtered Master Admin sidebar, Design System V2 & Vite manifest verification.
- **Static & Security Gates:** `composer audit`, `npm audit --omit=dev`, `vendor/bin/pint --test`, `npm run build`, `git diff --check`.
- **Limitations:** No automated Playwright/Cypress E2E suite in `package.json`; live paid API calls (Serper/Gemini/SMTP/production) are intentionally mocked in unit/feature tests.
