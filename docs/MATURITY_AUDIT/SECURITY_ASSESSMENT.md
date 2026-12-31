# SECURITY MATURITY ASSESSMENT — SEO TRACKER

**Kerangka Acuan:** OWASP ASVS 5.0, OWASP Top 10 (2025), UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi (UU PDP).  
**Tanggal Evaluasi:** 31 Desember 2026

---

## 1. Kontrol Keamanan yang Sudah Terverifikasi di Source Code
- **Authentication & Session:** Session regeneration saat login/register, password hashed bcrypt, login/OTP rate limiter (`throttle:15,1`, `otp-requests`, `otp-verify`), Email OTP 6 digit disimpan sebagai HMAC-SHA256 hash (`code_hash`) dan single-use + lockout 5 percobaan gagal.
- **Authorization & Tenant Isolation:** Pemisahan ketat `EnsureMasterAdmin` vs `EnsureCompanyAdmin` vs `EnsureUserHasRole`, `TenantContextService::assertBelongsToActiveCompany()`, `WebsiteAccessService`, serta least-privilege `User::hasPlatformCapability()` (`platform_admin`, `support_agent`, `billing_support`, `technical_support`). Company Admin **tidak pernah** otomatis menjadi Master Admin.
- **Web App Security:** Proteksi SSRF pada crawler (`IpSafetyClassifier`, `DestinationValidator`, IP pinning `CURLOPT_RESOLVE`, blokir localhost/private IP/cloud metadata), formula-injection sanitization di `SpreadsheetCellSanitizer`, PDF `isRemoteEnabled=false`, HTTP security headers (`AddSecurityHeaders`), CSRF protection aktif, dan internal support notes dipisahkan secara eksplisit (`publicMessages` vs `messages`).
- **Secrets & Privacy:** Kredensial Google OAuth, Service Account JSON, Email Provider, SERP API key, dan Gemini API key disimpan terenkripsi (`Crypt::encryptString` / `encrypted:array`) dan tidak pernah dikirim ke browser. Sinyal IP anti-abuse menggunakan keyed HMAC-SHA256 + masked `/24` prefix dengan retensi 90 hari (`TrialAbuseService`).
- **Audit Logging:** `ActivityLogger` mencatat login, registrasi, perubahan role/company, verifikasi, subscription, konfigurasi integrasi, keputusan abuse, support session, dan penghapusan data terjadwal secara append-only.

## 2. Backup & Disaster Recovery Plan (Baseline Operasional)
- **Target RPO (Recovery Point Objective):** ≤ 24 jam (backup harian MySQL terenkripsi + arsip `storage/app/private`).
- **Target RTO (Recovery Time Objective):** ≤ 2 jam untuk restore penuh database dan konfigurasi aplikasi.
- **Catatan Kejujuran:** Uji restore periodik pada lingkungan staging terpisah **wajib** dijadwalkan secara operasional oleh tim infrastruktur; keberadaan file dump saja belum cukup membuktikan kesiapan pemulihan.

## 3. Residual Risks (Memerlukan Human Security Review & Pentest)
1. **Composer Patching:** 47 advisories pada `composer.lock` perlu di-patch melalui jendela maintenance terkendali.
2. **Manual Penetration Testing & DAST:** Automated PHPUnit test suite tidak menggantikan penetration test pihak ketiga (IDOR lintas endpoint kompleks, race condition pembayaran ketika payment gateway live aktif, dan konfigurasi TLS/WAF server).
