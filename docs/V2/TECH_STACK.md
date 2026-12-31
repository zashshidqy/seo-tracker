# SEO TRACKER V2 — Technology Stack Evaluation

| Layer | Technology | Version (Verified) | Decision | Rationale |
|---|---|---|---|---|
| **Backend Runtime** | PHP | `8.3.16` (`^8.3`) | **Keep** | Active LTS security support, native compatibility with Laragon & cPanel/VPS |
| **Backend Framework** | Laravel | `13.50.0` (upgraded from `13.45.0`) | **Upgraded** | Resolved all 47 Composer security advisories (`composer audit` = 0) |
| **Frontend Rendering** | Laravel Blade + Bootstrap 5.3 + Design System V2 | `5.3.3` + `design-system-v2.css` | **Improved** | Compact SaaS design tokens, zero SPA rewrite risk, 294+ backend tests preserved |
| **Frontend Build** | Vite | `7.3.8` (`^7.0.7`) | **Keep** | 1.48s production builds, `npm audit --omit=dev` = 0 vulnerabilities |
| **Database** | MySQL | `8.4.3` | **Keep** | 66 tables, 44 safe additive migrations, SHA-256 hash keys |
| **Reports** | DomPDF (`3.1.2`) + PhpSpreadsheet (`5.14.0`) | Upgraded | **Keep** | Formula-safe `.xlsx` and SSRF-safe PDF (`isRemoteEnabled=false`) |
| **MFA** | Pure-PHP RFC 6238 `TotpService` | Custom | **Added** | Zero third-party dependency, constant-time HMAC-SHA1 verification + 8 hashed recovery codes |
| **CI/CD** | GitHub Actions (`.github/workflows/ci.yml`) | Added | **Added** | Automated PHPUnit, Pint, Composer audit, NPM audit, Vite build |
