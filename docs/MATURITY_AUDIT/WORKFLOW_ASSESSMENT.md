# WORKFLOW ASSESSMENT — SEO TRACKER

**Tanggal Evaluasi:** 31 Desember 2026

| User Journey | Alur Terimplementasi | Validasi & Guardrails | Status |
|---|---|---|---|
| **1. Registration** | Register (Nama, Perusahaan, Email Kerja, 1 Field Telepon E.164, Password, Terms + Marketing Consent opsional) → IP Risk Scoring → Lead Capture → Email OTP → Onboarding | E.164 normalizer, HMAC IP risk check, consent terpisah & dapat dicabut di Profil | **Defined & Tested** |
| **2. Website Setup** | Add Website (domain/platform/property type) → 4-Step Verification Wizard (HTML Meta Tag utama, DNS TXT, HTML File, GA/GTM jujur) → One-Click Google OAuth / Service Account / CSV Fallback → Sync | SSRF protection, domain conflict check, pemisahan tegas TagDetected vs GSC Connected | **Defined & Tested** |
| **3. Article Audit** | Open Article → Cek freshness TTL → Reuse hasil audit segar atau antrekan 1 job atomik (5 user membuka artikel sama ≠ 5 audit) → Review 21 kaidah → Re-crawl → Before/After Validate Fix | Atomic deduplication (`OnDemandArticleAuditService`), batas 10 artikel kanonik pada Trial | **Defined & Tested** |
| **4. Keyword & SERP** | Auto-sync GSC / Manual Keyword → Pemetaan Artikel via canonical URL hash → SERP Check (Serper/SerpApi) → Deteksi semua Own Pages + Competitor Results (Marketplace terpisah dari Sponsored) → Compare Pages | Canonical URL normalizer (`http/https`, `www/m`, `utm_*`), konteks negara/bahasa/device | **Defined & Tested** |
| **5. Subscription Lifecycle** | Trial Active (7 hari) → Pengingat H-3 & H-1 → Grace Period (7 hari, read-only + export) → Expired & Deletion Scheduled (30 hari) → Upgrade membatalkan jadwal hapus, atau Purge aman | Transaction + `lockForUpdate()`, idempotent scheduler `app:process-trial-lifecycle` | **Defined & Tested** |
| **6. Master Admin & Support** | Master Login → Console terpisah → Companies / Plans / Leads / Support Tickets (catatan internal tersembunyi) / Trial & IP Abuse / Integrations / Audit Logs | Middleware `master-admin`, `hasPlatformCapability()`, Controlled Support Mode beralasan | **Defined & Tested** |
