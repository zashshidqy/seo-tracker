# ARCHITECTURE DECISION SUMMARY — SEO TRACKER

Ringkasan keputusan arsitektur formal yang terdokumentasi di `docs/ARCHITECTURE/ADR/`:

1. **[ADR-001: Modular Monolith & Stack Retention](../ARCHITECTURE/ADR/ADR-001-modular-monolith-and-stack.md)** — Mempertahankan Laravel 13 + PHP 8.3 + MySQL 8.4 + Blade/Vite sebagai Modular Monolith dengan 13 modul domain logis.
2. **[ADR-002: Customer Workspace vs Master Admin Control Plane](../ARCHITECTURE/ADR/ADR-002-customer-vs-master-admin-separation.md)** — Pemisahan keras di backend (middleware, policy, layout, secret storage, dan `platform_role` least privilege) tanpa memecah deployment menjadi 2 server/repo secara prematur.
3. **[ADR-003: Database-Driven Subscription, 7-Day Trial & Auto Lifecycle](../ARCHITECTURE/ADR/ADR-003-database-driven-subscription-and-trial-lifecycle.md)** — Seluruh durasi trial (default 7 hari), batas artikel (default 10 artikel kanonik), masa tenggang (7 hari), dan jadwal retensi (30 hari) dikelola Master Admin melalui database tanpa ubah kode.
