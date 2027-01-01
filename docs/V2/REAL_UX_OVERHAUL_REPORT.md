# REAL PRODUCT AUDIT & UX OVERHAUL REPORT — SEO TRACKER V2

- **Tanggal:** 1 Januari 2027
- **Branch:** `feat/seo-tracker-v2`
- **Stack:** Laravel 13, PHP 8.3.16, Blade, Bootstrap 5, Design System V2 (`resources/css/design-system-v2.css`), Vite 7.3.8
- **Referensi Kualitas UI/UX:** Linear · Stripe · Vercel

---

## A. REAL APPLICATION AUDIT

### 1. Transparansi Akses Lingkungan & Metodologi Eksplorasi

- **Production (`https://seo.securesystem.id`):** Tidak dapat dimasuki melalui `chrome_devtools` MCP karena Chrome desktop pengguna belum menjalankan remote debugging (`DevToolsActivePort` ENOENT), serta kredensial akun production tidak ditempelkan. Sesuai aturan keamanan, tidak dilakukan upaya bypass autentikasi atau modifikasi data production.
- **Real Browser Multi-Role Audit (Environment Terisolasi):** Untuk melakukan inspeksi tampilan dan alur kerja nyata secara langsung di browser (bukan sekadar membaca source code), audit dilakukan menggunakan **Chromium headless (`msedge.exe --headless=new` + Chrome DevTools Protocol)** pada aplikasi yang berjalan di `http://127.0.0.1:18792` dengan database SQLite terisolasi (tanpa menyentuh MySQL lokal `seo_tracker` maupun production).
- **Peran (Role) yang Diaudit Langsung:**
  1. `Guest` (Landing Page, Login, Register)
  2. `Company Admin` (`PT Sinar Digital` — Trial 7 hari, website `sinardigital.example.test`, 4 artikel, 4 audit, 3 SEO issues, keyword inventory, kompetitor, tim)
  3. `SEO Staff` (`Dimas Pratama` — operasional konten, artikel, audit, issues, keyword)
  4. `Management` (`Hendra Kusuma` — dashboard eksekutif, GSC performance, reports)
  5. `Master Admin` (`Master Admin QA` / `platform_owner` — platform console, companies, plans, billing, tickets, leads, SERP providers, anti-abuse, system health, account & MFA)
- **Cakupan Halaman & Viewport:** **35 halaman** lintas 5 role diuji di **5 viewport** (`1440px`, `1366px`, `768px`, `390px`, `360px`) = **175 pemeriksaan viewport** + pengujian interaksi buka/tutup Mobile More Sheet.

### 2. Daftar Lengkap 35 Halaman yang Dibuka & Diperiksa

| Role | Halaman yang Dibuka |
| :--- | :--- |
| **Guest (3)** | `/`, `/login`, `/register` |
| **Company Admin (15)** | `/dashboard`, `/websites`, `/websites/1`, `/seo-analysis`, `/articles`, `/audits`, `/seo-issues`, `/keyword-inventory`, `/keyword-inventory/1?tab=competitors`, `/competitors`, `/performance`, `/reports`, `/company/team`, `/company/subscription`, `/support-tickets` |
| **SEO Staff (4)** | `/dashboard`, `/articles`, `/seo-issues`, `/keyword-inventory` |
| **Management (3)** | `/dashboard`, `/reports`, `/performance` |
| **Master Admin (10)** | `/master-admin`, `/master-admin/companies`, `/master-admin/plans`, `/master-admin/billing`, `/master-admin/tickets`, `/master-admin/leads`, `/master-admin/serp-provider`, `/master-admin/abuse-events`, `/master-admin/system`, `/master-admin/account` |

### 3. Peta Alur Pengguna (Actual Flow Map)

- **Customer Workspace (`Company Admin` / `SEO Staff` / `Management`):**
  - Login → `Dashboard` (4 KPI SEO langsung above-the-fold + antrean aksi prioritas) → `Websites` (khusus Company Admin: verifikasi meta tag & koneksi GSC) → `SEO Analysis` (`Overview`, `Site Audit`, `Pages & Content`, `SEO Issues`, `AI SEO Assistant`) → `Search Intelligence` (`Keyword Inventory`, `Search Performance`, `Competitors`) → `Reports` → `Team & Settings` (`Team Members`, `Subscription`, `Company Settings`, `Company Verification`, `AI Usage & Credits`, `Support Tickets`, `Profile`).
- **Master Admin Console (`Master Admin`):**
  - Login → `Platform Overview` (`/master-admin`) → `Customers` (`Companies`, `Verification & Disputes`, `Users & Domains`, `Internal Workspace`) → `Commercial` (`Plans & Add-ons`, `Billing & Invoices`) → `Customer Operations` (`Customer Leads`, `Support Tickets`) → `Integrations` (`Google Integration`, `SERP & Free Discovery`, `Email Configuration`) → `Platform Operations` (`System Health`, `Trial & Anti-Abuse`, `Account & MFA`).

### 4. Daftar 14 Masalah Nyata yang Ditemukan Saat Eksplorasi Browser BEFORE

| # | Kategori | Halaman / Area | Temuan Aktual pada Screenshot BEFORE |
| :-: | :--- | :--- | :--- |
| 1 | **Permission Bug** | `/competitors` | `Company Admin` tidak dapat melihat tombol `Discover Competitors` karena `CompetitorIntelligenceController::canMutate()` hanya mengecek legacy `isAdmin() \|\| isSeoStaff()`. |
| 2 | **UX / Hierarchy** | `/dashboard` (Customer) | Bagian paling atas halaman dipenuhi `Monitoring Kondisi Sistem` (database driver `sqlite 0 ms`, queue `pending/failed`), sehingga KPI SEO penting terdorong jauh ke bawah lipatan layar dan info backend internal bocor ke pelanggan. |
| 3 | **Double-Escaped HTML** | 10 halaman (15 tempat) | Judul kartu seperti `Antrean &amp; Infrastruktur`, `SERP Results &amp; Competitor Pages`, dan `Profil &amp; Otorisasi Platform` tampil literal `&amp;` karena passing `&amp;` ke atribut Blade component `<x-nb.card title="...">`. |
| 4 | **Visual Clutter** | `/articles` | Header masih berupa kotak tebal ber-border ganda; tombol `Import & Sync` dan `+ Tambah Artikel` mengulang toolbar; setiap baris tabel memuat 4 tombol (`Audit`, `Detail`, `Edit`, `Arsipkan`) yang wrap dan menghasilkan 53 tombol pada halaman kecil. |
| 5 | **Unnecessary Scrollbar** | `/articles`, `/seo-issues` | Tabel pendek (3–4 baris) memunculkan vertical scrollbar di sisi kanan karena `.nb-sticky-table-wrap` (`max-height: 68vh; overflow: auto`) dan `.table-responsive` dengan margin bawah `.table`. |
| 6 | **Sidebar Truncation** | Sidebar Desktop (`1440px`) | Label `Competitor Intelligence` terpotong menjadi `Competitor Intelligen...`. |
| 7 | **Mobile Tab Truncation** | Mobile Bottom Nav (`390px`) | Tab ke-4 `Performance` terpotong menjadi `Performan...`. |
| 8 | **Mobile Card Overflow** | Mobile More Sheet (`390px`) | Kartu akun pada bottom sheet menyebabkan badge role keluar menabrak tepi kanan kartu, dan menu `System Health` ikut tampil untuk pelanggan. |
| 9 | **Inconsistent Role Label** | Mobile More Sheet (`390px`) | `Company Admin` ditampilkan dengan label legacy role (`Management`) alih-alih peran perusahaan aktif (`Company Admin`). |
| 10 | **Missing Page Metadata** | `/company/team` | Tidak mendeklarasikan `@section('page_title')` dan `@section('breadcrumb')`, sehingga topbar menampilkan fallback `SEO TRACKER / SEO TRACKER`. |
| 11 | **Illogical Trial Action** | `/company/subscription` | Breadcrumb salah (`Billing` alih-alih `Subscription`), dan tombol `Batalkan Perpanjangan Otomatis` tetap muncul saat status perusahaan masih `Free Trial` (bukan langganan berbayar aktif). |
| 12 | **Typography Break** | `/master-admin` | Daftar `Platform Audit Events` menampilkan slug mentah `company_subscription_updated` yang pecah di tengah kata (`upd / ated`). |
| 13 | **Confusing Pricing Copy** | `/master-admin/plans` | Paket komersial berstatus draft dengan harga `0` tampil sebagai `Rp 0 / bulan`, berisiko disalahartikan sebagai paket gratis. |
| 14 | **Visual Noise & Scrollbar** | `/seo-issues`, `/master-admin` | Rule key menggunakan tag `<code>` magenta terang yang mengganggu hierarki visual; sidebar gelap Master Admin menampilkan scrollbar abu-abu terang default Windows. |

---

## B. BEFORE & AFTER

Seluruh perbaikan diverifikasi ulang dengan screenshot nyata pada browser Chromium (`scratch/v2_ux_before` vs `scratch/v2_ux_after`).

| Halaman / Komponen | BEFORE (Kondisi Awal) | AFTER (Setelah Overhaul & Terverifikasi Visual) |
| :--- | :--- | :--- |
| **Customer Dashboard (`1440px` & `390px`)** | Atas layar dipenuhi kartu teknis `Monitoring Kondisi Sistem` (`Database sqlite`, `Queue pending/failed`). KPI SEO terdorong ke bawah. | 4 KPI eksekutif langsung di atas lipatan layar (`Artikel Aktif`, `Rata-rata Skor SEO: 73.0`, `SEO Issues Terbuka`, `GSC Clicks`), diikuti antrean kompak `Yang Perlu Dilakukan`. Telemetry backend internal disembunyikan dari pelanggan (tetap eksklusif Master Admin). |
| **Pages & Content (`/articles`, `1440px`)** | Box header tebal, 4 tombol menumpuk per baris, muncul vertical scrollbar di sisi kanan tabel pendek. | Borderless header Linear-style dengan `Import & Sync` + `+ Tambah Artikel` di kanan atas, 1 tombol primer `Audit` + menu `⋯` (`Detail`, `Edit`, `Arsipkan`), dan **zero vertical scrollbar** pada tabel. |
| **Competitors (`/competitors`, `1440px`)** | Tombol `Discover Competitors` hilang untuk `Company Admin`; sidebar terpotong `Competitor Intelligen...`. | Tombol biru `Discover Competitors` tampil dan aktif untuk `Company Admin`; label sidebar ringkas `Competitors` tampil utuh tanpa truncation. |
| **Keyword SERP (`/keyword-inventory/1?tab=competitors`)** | Judul kartu tampil `SERP Results &amp; Competitor Pages`. | Tampil bersih `SERP Results & Competitor Pages` beserta badge klasifikasi (`Direct Competitor`, `Marketplace`, `News / Media`). |
| **SEO Issues (`/seo-issues`, `1440px`)** | Tag `<code>` magenta mencolok + vertical scrollbar di sisi kanan tabel. | Pill monospace netral `.v2-rule-tag` (`meta_description_length_4`) yang harmonis + **zero vertical scrollbar**. |
| **Mobile Bottom Nav & More Sheet (`390px`)** | Tab `Performan...` terpotong; badge role keluar border; menu `System Health` bocor ke pelanggan; menampilkan `Management`. | Tab ringkas `Search` tanpa truncation; badge biru `Company Admin` rapi di dalam border kartu; `System Health` disembunyikan dari pelanggan. |
| **Team & Subscription (`/company/team`, `/company/subscription`)** | Breadcrumb fallback `SEO TRACKER`; tombol `Batalkan Perpanjangan Otomatis` muncul saat Free Trial. | Breadcrumb akurat (`SEO TRACKER / Team Members` & `SEO TRACKER / Subscription`); tombol pembatalan auto-renew hanya tampil untuk langganan `active`. |
| **Master Admin Console (`/master-admin`, `/master-admin/plans`)** | `Antrean &amp; Infrastruktur`, `company_subscription_updated` pecah tengah kata (`upd / ated`), scrollbar terang di sidebar gelap, paket draft `Rp 0 / bulan`. | `Antrean & Infrastruktur` bersih, event terformat `Company Subscription Updated` / `Logged In`, scrollbar tipis dark-slate elegan, paket draft `Harga Belum Diatur`. |

---

## C. IMPLEMENTATION REPORT

### 1. Daftar File yang Diubah (23 File)

- **Backend / Business Logic (2 file):**
  - `app/Http/Controllers/CompetitorIntelligenceController.php` — Memperbaiki `canMutate()` agar mencakup `$user->isMasterAdmin() || $user->isCompanyAdmin()`.
  - `app/Services/Dashboard/DashboardSummaryService.php` — Menambahkan perhitungan metrik `average_score` (rata-rata skor audit HTML aktual dari database) ke `buildAuditSummary()`.
- **Design System & CSS (1 file):**
  - `resources/css/design-system-v2.css` — Borderless Linear/Stripe `.nb-page-header`, topbar kompak `56px`, eliminasi inner vertical scrollbar tabel (`.nb-sticky-table-wrap`, `.table-responsive`, margin bawah `.table`), custom dark-slate scrollbar untuk `.ma-sidebar`, styling `.saas-action-item`, perbaikan wrapping `.nb-sheet-account`, neutral `.v2-rule-tag`, dan lebar sidebar desktop `256px`.
- **Navigation & Mobile Shell (2 file):**
  - `resources/views/partials/sidebar.blade.php` — Label `Competitors` anti-truncation.
  - `resources/views/partials/mobile-nav.blade.php` — Tab `Search`, tampilan label peran perusahaan aktif (`$activeCompanyRole?->label()`), dan penghapusan `System Health` untuk pelanggan non-Master Admin.
- **Workspace & Master Admin Views (16 file):**
  - `resources/views/dashboard/index.blade.php` — Executive KPI strip above-the-fold dan pembatasan `Monitoring Kondisi Sistem` khusus Master Admin.
  - `resources/views/articles/index.blade.php` — Borderless header actions dan perampingan aksi tabel menjadi `Audit` + `⋯`.
  - `resources/views/seo-issues/index.blade.php` — Penerapan `.v2-rule-tag`.
  - `resources/views/company/team.blade.php` — Penambahan `page_title` dan `breadcrumb`.
  - `resources/views/company/subscription.blade.php` — Perbaikan `breadcrumb` dan pembatasan tombol batal auto-renew hanya saat `status === 'active'`.
  - `resources/views/master-admin/dashboard.blade.php` — Pemformatan human-readable `Platform Audit Events` + perbaikan `&amp;`.
  - `resources/views/master-admin/plans.blade.php` — Copy `Harga Belum Diatur` untuk paket draft komersial `price_amount === 0`.
  - Perbaikan 15 double-escaped `&amp;` di 9 file Blade tambahan: `article-performance/index`, `company/settings`, `keyword-inventory/compare`, `keyword-inventory/show`, `keywords/index`, `keywords/show`, `master-admin/account`, `master-admin/email-provider`, `master-admin/platform`.
- **Automated Regression Tests (2 file):**
  - `tests/Feature/ResponsiveMonitoringUiTest.php` — Penyelarasan ekspektasi bahwa telemetry `nb-health-strip` eksklusif Master Admin dan tidak tampil di Dashboard pelanggan.
  - `tests/Feature/V2NavigationAndDesignSystemTest.php` — Penambahan regression test untuk akses `Discover Competitors` bagi Company Admin, isolasi telemetry pelanggan, metadata Team/Subscription, dan zero double-escaped `&amp;` pada halaman Master Admin.

---

## D. TEST REPORT

| Lapisan Pengujian | Cakupan | Hasil |
| :--- | :--- | :--- |
| **Vite Production Build** | `npm run build` (`app-BpFx4t8w.css`, `app-BdcIQ39K.js`) | **PASSED** (`1.30s`) |
| **Real Browser Multi-Role Audit (AFTER)** | 35 halaman × 5 role × 5 viewport (`1440, 1366, 768, 390, 360px`) + interaksi Mobile More Sheet | **PASSED** — `175/175 checks`, `0 overflows`, `0 consoleErrors`, `0 netFailures` |
| **Visual Inspection (Human-Eye Verification)** | 8 screenshot AFTER (`dashboard 1440/390`, `mobile-more-sheet 390`, `articles 1440`, `seo-issues 1440`, `seo-staff`, `management`, `master-admin 1440`, `subscription 1440`) | **VERIFIED CLEAN** — zero error, zero scrollbar, zero truncation, zero backend leak |
| **PHPUnit Full Regression Suite** | `php artisan test --compact` | **PASSED** — **296 passed (3.830 assertions), 0 failed** |
| **Code Style (Laravel Pint)** | `vendor/bin/pint --test` | **PASSED** |
| **Whitespace / Patch Hygiene** | `git diff --check` | **PASSED** (`0` warnings) |

---

## E. REMAINING ISSUES (HONEST BACKLOG)

1. **Verifikasi Browser Langsung pada Production (`https://seo.securesystem.id`):** Belum dapat dilakukan otomatis karena Chrome lokal tidak membuka port remote debugging (`DevToolsActivePort`) dan kredensial production tidak tersedia. Disarankan melakukan smoke-check visual setelah deployment branch `feat/seo-tracker-v2`.
2. **Integrasi Live Eksternal Belum Dinyalakan:** Payment gateway otomatis (`unconfigured` — masih verifikasi manual oleh Master Admin), provider SERP eksternal berbayar/SearXNG production, dan SMS OTP belum diaktifkan karena membutuhkan kredensial/infrastruktur eksternal yang tidak boleh dipicu selama audit.
3. **E2E Browser Automation Permanen di CI:** Audit browser Chromium pada sesi ini dijalankan melalui skrip QA scratch terisolasi; penambahan Playwright E2E permanen di `.github/workflows/ci.yml` dapat dilakukan pada iterasi berikutnya bila diinginkan.
