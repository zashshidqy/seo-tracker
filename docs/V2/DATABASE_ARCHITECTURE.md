# SEO TRACKER V2 — Database Architecture

- **Engine:** MySQL `8.4.3` (66 tables, **44 safe additive migrations** executed; zero destructive `migrate:fresh` or table drops).
- **V2 Additive Migrations Added:**
  1. `2026_12_31_000200_add_mfa_columns_to_users_table.php` — adds nullable `mfa_secret_encrypted`, `mfa_enabled_at`, `mfa_recovery_codes` to `users`.
  2. `2026_12_31_000300_sync_free_trial_v2_defaults.php` — idempotently aligns legacy unconfigured `free_trial` plan row (`300` -> `10` articles, `14` -> `7` days) without modifying any existing customer `subscriptions.plan_snapshot`.
- **Integrity Safeguards:** SHA-256 `CHAR(64)` unique hash columns (`articles.normalized_url_hash`, `keyword_page_appearances.normalized_url_hash`, `gsc_performance_rows.property_hash` / `dimensions_hash`), soft deletes on `audits`/`seo_issues`/`articles`/`websites`, transactional `lockForUpdate()` on SERP quota updates and scheduled trial purges.
