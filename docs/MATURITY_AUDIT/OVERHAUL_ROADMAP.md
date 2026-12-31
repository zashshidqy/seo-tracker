# GRAND OVERHAUL ROADMAP — SEO TRACKER

## Tahap 1 — Selesai pada Branch `feat/saas-maturity-overhaul` (31 Desember 2026)
1. **Discovery & ADRs:** Inventaris penuh aplikasi, matriks fungsionalitas jujur, audit dependensi (`composer audit` & `npm audit`), dan 3 ADR arsitektur.
2. **IP Anti-Abuse & Privacy (UU PDP):** Risk scoring multi-sinyal berbasis HMAC IP pseudonymized, masked `/24` prefix, proteksi shared office/carrier NAT (tidak hard-block dari 1 sinyal IP saja), retensi 90 hari, serta konsol peninjauan Master Admin (`/master-admin/abuse-events`).
3. **Registration & Customer Leads:** Satu kontrol nomor telepon (country code + E.164), nama perusahaan, checkbox marketing consent terpisah (default unchecked + versi + timestamp + pencabutan di Profil), serta CRM Customer Leads khusus Master Admin (`/master-admin/leads`).
4. **7-Day Trial Default, 10-Article Limit & Auto Data Lifecycle:** Single source of truth di `SubscriptionSettingsService` (default 7 hari trial, 10 artikel kanonik, 7 hari grace period, 30 hari retensi purge — seluruhnya configurable dari Master Admin), countdown backend di sidebar, serta `TrialLifecycleService` + command harian `app:process-trial-lifecycle`.
5. **SERP Own-Page Detection & Marketplace Filter:** Canonical URL matching lintas `http/https`, `www/m`, trailing slash, dan parameter `utm_*`/`fbclid`/`gclid`; pemisahan `domain_group` (`marketplace`, `directory`, `social`, `news`, `government`, `competitor`) dari `is_sponsored` tanpa menghapus hasil asli di DB.
6. **Landing Page & Master Admin Ticketing:** Landing page 12 seksi dinamis berbasis konfigurasi trial aktif, serta Customer Support Ticketing (`/support-tickets` & `/master-admin/tickets`) dengan isolasi tenant dan catatan internal tersembunyi + `platform_role` least privilege.
7. **UI/UX Contrast & QA:** Perbaikan kontras checkbox/form (`#0f172a` border + focus ring biru), production Vite build, full regression test suite, dan live browser responsive audit.

## Tahap 2 — Pra-Launch Komersial (Memerlukan Persetujuan Bisnis & Infrastruktur)
1. Patching Composer advisories (`composer update` minor/patch) + verifikasi full regression suite.
2. Integrasi Payment Gateway resmi (Midtrans/Xendit/Stripe) lengkap dengan signature webhook verification & idempotency.
3. Aktivasi Email Provider produksi (SMTP/Resend/Brevo) & opsional SMS/WhatsApp OTP provider.
4. Uji restore backup database terotomasi & external penetration test sebelum onboarding massal pelanggan komersial.
