# ADR-001: Modular Monolith Architecture & Technology Stack Retention

**Status:** Accepted  
**Tanggal:** 31 Desember 2026  
**Konteks:** Evaluasi Tech Stack & Skalabilitas SEO TRACKER (Phase 1)

## Kondisi Saat Ini
SEO TRACKER berjalan pada stack **Laravel 13.x (`laravel/framework` ^13.0)**, **PHP 8.3.16**, **MySQL 8.4.3**, **Blade + Bootstrap 5.3 + Custom Neobrutalism CSS**, **Chart.js 4.6**, dan **Vite 7.3.8** dengan **55+ Eloquent Models**, **100+ Service classes**, **8 Queue Jobs**, dan **12 Scheduled/Artisan Commands**.

## Permasalahan
1. Evaluasi apakah aplikasi perlu di-rewrite ke React/Next.js SPA atau dipecah menjadi microservices agar siap menjadi SaaS multi-tenant.
2. `composer audit` mendeteksi **47 security advisories pada 13 package Composer** (termasuk `laravel/framework < 13.46.0`, `guzzlehttp/guzzle`, `egulias/email-validator`, `symfony/routing`) karena `composer.lock` belum diperbarui dengan patch keamanan minor/patch.
3. `npm audit --omit=dev` melaporkan **0 vulnerabilities**.

## Alternatif Teknologi
1. **Rewrite penuh ke React/Next.js + Go/Node Microservices:** Biaya migrasi sangat tinggi, mematahkan 250+ automated tests existing, memperbesar kompleksitas deployment shared/cPanel & VPS tanpa bottleneck traffic nyata.
2. **Modular Monolith Laravel 13 + Patch Keamanan Terjadwal (Dipilih):** Mempertahankan Blade + Vite + Laravel Queue/Scheduler sambil mempertegas batas modul domain di `app/Services/{Domain}` dan API boundary internal.

## Keputusan
**KEEP & IMPROVE** stack saat ini sebagai **Modular Monolith** dengan 13 batas modul logis: Identity & Auth, Organization & Tenant, Website Management, SEO Analysis, Crawling, Search Intelligence, Competitor Intelligence, Billing & Subscription, Usage & Entitlements, Customer Support, Notifications, Platform Administration, dan Audit & Security.

## Alasan, Risiko & Dampak Jangka Panjang
- **Alasan:** Laravel 13 + PHP 8.3 + MySQL 8.4 memiliki dukungan aktif, performa tinggi untuk workload CRUD/queue/reporting, cocok dengan hosting produksi (`seo.securesystem.id`) maupun migrasi ke VPS/Redis di masa depan, serta memiliki produktivitas developer tertinggi.
- **Risiko:** Keterlambatan patching Composer membuka celah CVE di layer framework/HTTP client. Mitigasi: jadwalkan `composer update` patch-only secara terkendali diikuti full regression test suite.
- **Dampak Jangka Panjang:** Batas modul di `app/Services/` memungkinkan ekstraksi worker crawler atau queue service terpisah di masa depan tanpa rewrite bisnis inti.
