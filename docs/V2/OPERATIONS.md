# SEO TRACKER V2 — Infrastructure & Operations

## CI/CD Pipeline
- `.github/workflows/ci.yml` executes on every push/PR:
  - PHP 8.3 + `composer install` + `composer audit` + `vendor/bin/pint --test` + `php artisan test --compact`
  - Node 22 + `npm ci` + `npm audit --omit=dev` + `npm run build`

## Backup & Restore Verification
- Linux/cPanel/VPS: `scripts/backup-verify.sh` (consistent `--single-transaction` MySQL dump, gzip verification, SHA-256 checksum, zero hardcoded secrets).
- Windows Laragon: `scripts/backup-verify.ps1`.
- Restore testing must always be run against a staging/disposable database — never production directly.

## Queue & Scheduler (Required in Production)
- `QUEUE_CONNECTION=database` (or Redis on VPS upgrade): run persistent worker (`php artisan queue:work --sleep=3 --tries=3 --timeout=120`) or cPanel periodic cron `queue:work --stop-when-empty --max-time=50`.
- Cron every minute: `* * * * * /path/to/php artisan schedule:run >> /dev/null 2>&1` powering:
  - `01:30` daily: `app:process-trial-lifecycle`
  - `02:30` daily: `app:dispatch-gsc-sync` (now includes `QueryPagePerformance`!)
  - `04:00` Mon: `app:run-weekly-serp-tracking --limit=50`
  - `04:30` Mon: `app:monitor-competitor-changes --max-pages=10`
