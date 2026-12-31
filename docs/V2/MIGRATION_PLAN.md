# SEO TRACKER V2 — Safe Production Migration & Rollback Plan

## Zero-Data-Loss Upgrade Checklist (`origin/main` -> `feat/seo-tracker-v2`)
1. **Backup First:** Run `bash scripts/backup-verify.sh` on production server and confirm `.sql.gz` + `.sha256` integrity before pulling code.
2. **Pull & Install:** Pull approved branch, run `composer install --no-dev --prefer-dist --optimize-autoloader` (applies patched `composer.lock` with 0 advisories), upload/build Vite `public/build`.
3. **Run Additive Migrations:** `php artisan migrate --force` (strictly additive: adds nullable MFA columns to `users` and aligns unconfigured `free_trial` defaults only; never drops tables or touches customer `plan_snapshot`).
4. **Verify Platform Admin Flags:** Confirm platform owner account(s) have `is_master_admin = 1` and `platform_role = 'platform_admin'` before removing legacy `role=admin` privileges from non-platform accounts.
5. **Optimize & Smoke Test:** `php artisan optimize`, verify `/up`, `/login`, `/master-admin`, `/dashboard`, `/keyword-inventory`, queue worker, and cron `schedule:run`.
6. **Rollback Procedure:** Checkout previous commit tag, restore `composer.lock` dependencies, run `php artisan migrate:rollback --step=2` ONLY if needed (MFA columns are safely nullable so backward compatibility is preserved even without rollback), and `php artisan optimize:clear`.
