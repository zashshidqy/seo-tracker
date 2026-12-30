# Security & Multi-Tenant Audit — SEO TRACKER (Phase 0, 2 & 12)

## 1. Pemisahan Platform Master Admin vs Company Admin
- **Platform Master Admin:** Dikontrol secara eksklusif oleh kolom `users.is_master_admin = true` dan dilindungi di level routing/backend oleh middleware `EnsureMasterAdmin` (`app/Http/Middleware/EnsureMasterAdmin.php`).
- **Company Admin:** Dikontrol melalui keanggotaan `company_user` (`CompanyRole::CompanyAdmin`) dan hanya memiliki wewenang di dalam `active_company_id` miliknya sendiri. Company Admin ditolak (`403 Forbidden`) pada seluruh endpoint `/master-admin/*` termasuk Plans, Add-ons, Google OAuth global, Email Provider, Free Discovery / SERP Providers, dan Audit Operational Settings.
- **Support Session Terkendali:** Akses bantuan Master Admin ke workspace pelanggan wajib mencatat alasan, masuk ke audit log, menampilkan banner eksplisit, dan secara default berada dalam mode `READ-ONLY` sampai dilakukan eskalasi bertahap.

## 2. Isolasi Data Antar-Tenant & Pencegahan IDOR
- Setiap pengambilan dan mutasi `Website` (baik `own` maupun `competitor`), `Article`, `Audit`, `SeoIssue`, `KeywordInventoryItem`, `SeoImprovementLog`, dan `WebsiteChangeLog` memverifikasi kepemilikan `company_id` melalui `TenantContextService::assertBelongsToActiveCompany()` dan `WebsiteAccessService::canAccess()`.
- Deduplikasi *Automatic On-Demand Audit* menyertakan `company_id` dan `website_id` di dalam `dedup_key`, sehingga hasil audit tidak pernah bocor lintas perusahaan walaupun dua tenant memeriksa URL publik yang sama.

## 3. Keamanan Web Crawler & Anti-SSRF
- `DestinationValidator` + `IpSafetyClassifier` (`app/Services/Seo/Crawler/`) memblokir:
  - `localhost`, loopback (`127.0.0.0/8`, `::1`), private IPv4/IPv6 (`10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, `fc00::/7`, link-local `169.254.0.0/16` termasuk endpoint cloud metadata `169.254.169.254`).
  - Skema non-HTTP/HTTPS dan port selain `80`/`443`.
  - Setiap hop redirect divalidasi ulang terhadap DNS dan IP publik sebelum diikuti (mencegah *DNS rebinding* & *open-redirect SSRF*).
- Konfigurasi `SEARXNG_BASE_URL` di Master Admin juga memblokir endpoint metadata cloud dan IP privat mentah (`FreeDiscoveryConfigService`).
- `SitemapParser` menolak deklarasi `DOCTYPE`/`ENTITY` (`LIBXML_NONET`) untuk mencegah serangan XXE dan membatasi ukuran payload maksimal 5 MB.

## 4. Perlindungan Kredensial & Ekspor
- Seluruh API key provider, token OAuth Google, dan kredensial SMTP disimpan terenkripsi (`Crypt::encryptString` / cast `encrypted:array`), disembunyikan dari serialisasi model (`$hidden`), dan tidak pernah ditampilkan kembali di form HTML maupun log.
- Ekspor Excel menggunakan `SpreadsheetCellSanitizer` untuk mencegah *CSV/Excel Formula Injection*.
