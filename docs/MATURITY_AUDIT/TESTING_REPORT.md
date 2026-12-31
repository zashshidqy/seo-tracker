# TESTING & QA REPORT — SEO TRACKER

**Tanggal Pengujian:** 31 Desember 2026  
**Branch:** `feat/saas-maturity-overhaul`

---

## 1. Automated Test Suite (PHPUnit 12)
- **Full Regression Suite (`php artisan test`):** **285 passed (3,700+ assertions)**, 0 failed.
- **Suite Baru Overhaul (`tests/Feature/SaasMaturityOverhaulTest.php` — 5 tests, 87+ assertions):**
  1. Registrasi 1 kontrol nomor telepon (validasi & normalisasi E.164 `+62`/`+65`), checkbox marketing consent terpisah + timestamp/versi, pencabutan consent di Profil, dan isolasi Customer Leads khusus Master Admin.
  2. IP Anti-Abuse risk scoring: keyed HMAC pseudonymization + `/24` masked prefix, perlindungan shared office/NAT IP (1 sinyal IP tidak pernah hard-block permanen), multi-sinyal restriction, serta pengecualian Master Admin + audit log.
  3. Trial 7 hari default, batas 10 artikel kanonik (`DISTINCT normalized_url_hash`), countdown sidebar backend (CTA Upgrade hanya untuk pengelola langganan), transisi Grace Period → Deletion Scheduled, upgrade membatalkan jadwal purge & menjaga 100% data, purge aman & terisolasi untuk tenant expired, serta konfigurasi trial tanpa edit kode.
  4. SERP canonical URL matching (`http/https`, `www/m`, trailing slash, `utm_*`, `fbclid`), pemisahan `domain_group = marketplace` dari `is_sponsored`, dan pelestarian baris asli di database.
  5. Support Ticketing: isolasi tenant (403 lintas company), hidden internal notes (`is_internal_note = true` tidak pernah tampil ke customer), dan landing page dinamis 7 hari / 10 artikel.
- **Regresi SERP & Unified Wizard (`UnifiedWizardAndKeywordCompetitorTest`):** 5 passed, 0 failed.

## 2. Static Quality, Dependency Audit & Production Build
| Pemeriksaan | Perintah | Hasil |
|---|---|---|
| Code Style | `php vendor/bin/pint --test` | **PASS** (`{"tool":"pint","result":"passed"}`) |
| Production Build | `npm run build` (Vite 7.3.8) | **PASS** (`1.35s`, `app-DeKmzlvt.css` `385.55 kB`, `app-BdcIQ39K.js` `396.65 kB`) |
| NPM Audit (`--omit=dev`) | `npm audit --omit=dev` | **PASS** (`0 vulnerabilities`) |
| Composer Audit | `composer audit --no-interaction` | **ACTION REQUIRED** (`47 advisories` pada 13 package di `composer.lock` — dicatat di `KNOWN_ISSUES.md`) |
| Dry-Run Trial Lifecycle | `php artisan app:process-trial-lifecycle --dry-run` | **PASS** (`exit 0`, non-destruktif) |
| Live Browser Responsive QA | Headless Edge CDP (7 route × 7 viewport `320px`–`1440px`) | **PASS** (`49/49 checks`, `0 overflow`, `0 console error`, `0 network failure`) |

## 3. Batasan Pengujian
Automated tests memvalidasi alur bisnis, isolasi tenant, dan guardrails keamanan aplikasi secara deterministik, tetapi **tidak menggantikan** penetration testing manual pihak ketiga, load testing produksi, maupun uji restore backup infrastruktur.
