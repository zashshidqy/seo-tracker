# SEO TRACKER V2 — Product Vision

**Status:** Active V2 Single Source of Truth (Supersedes legacy single-tenant internship-only scope docs)  
**Baseline:** `feat/seo-tracker-v2` (branched from `feat/saas-maturity-overhaul` `a90b35b`)

## Dual-Character Product Principle
- **Simple at the surface (Customer Workspace):** Compact SaaS UI, 6 purpose-driven navigation areas (`Dashboard`, `Websites`, `SEO Workspace`, `Search Intelligence`, `Reports`, `Workspace`), zero backend/infrastructure clutter, automated on-demand auditing, evidence-backed recommendations.
- **Structured under the hood (Backend & Master Admin Control Plane):** Hard multi-tenant isolation, capability-enforced Master Admin console, SSRF-hardened crawling, atomic job deduplication, RFC 6238 TOTP MFA, database-driven pricing/trial lifecycle, and transparent source attribution (zero fake rankings, zero fake traffic).
