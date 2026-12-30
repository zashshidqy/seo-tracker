# Product Functionality Map — SEO TRACKER

Status legend: **Working** = ada automated test yang menjalankan alur backend-nya · **Requires External Configuration** = kode ada & teruji dengan HTTP fake, belum diverifikasi ke API live · **Partially Working** = sebagian alur teruji · **Not Implemented**.

> "Working" di sini berarti *teruji di test suite* (bukan sekadar halaman terbuka). Belum ada verifikasi visual manual lintas-perangkat pada fase ini.

## Company Workspace

| Menu | Purpose | Input | Output | Primary Action | Dependencies | Permissions | Backend | Status |
|---|---|---|---|---|---|---|---|---|
| Dashboard | Apa yang perlu diperhatikan | audits, issues, GSC, website | Needs Attention (fakta DB) + health | Perbaiki Meta / Tinjau Teknis | DB (+GSC) | semua role | `DashboardController` | Working |
| Websites | Kelola website & koneksi Google (wizard 4 langkah) | domain, verifikasi, OAuth | website terverifikasi + property GSC | Tambah Website | Google OAuth platform | Admin, Company Admin | `WebsiteConnectionController` | Working / OAuth: Requires External Configuration |
| SEO Analysis → Overview | Indikator 5 pilar mandiri | audit & GSC | pilar, distribusi halaman | Jalankan SEO Checker | Crawler | semua role | `SeoAnalysisController`, `NativeSeoIntelligenceService` | Working |
| SEO Analysis → Site Audit | Hasil audit & riwayat/bandingkan | URL halaman | snapshot, checks, issues | Jalankan Audit | Queue worker | audit: Admin/Staff | `AuditController`, `SeoAuditService` | Working |
| SEO Analysis → Pages & Content | Inventaris halaman, detail & Before/After | sitemap/WP/CSV/manual | temuan 4 bucket, improvement log | Catat Perbaikan → Validate Fix | Crawler | semua lihat; Admin/Staff ubah | `ArticleController`, `SeoImprovementController` | Working |
| SEO Analysis → SEO Issues | Triase temuan | audit | issue + status | Update status | — | semua lihat | `SeoIssueController` | Working |
| SEO Analysis → AI SEO Assistant | Saran AI atas data tersedia | artikel + opsional GSC | rekomendasi AI | Analyze | Gemini API key | feature flag | `AiSeoAssistantController` | Requires External Configuration |
| Search Intelligence → Keyword Inventory | Inventaris keyword, halaman sendiri, compare | GSC, SERP, manual | keyword, own pages, snapshot | Refresh Ranking / Compare | GSC, SERP provider | Admin/Staff mutasi | `KeywordInventoryController` | Working / SERP: Requires External Configuration |
| Search Intelligence → Rank Tracking (BETA) | Posisi organik per artikel & keyword | keyword manual | posisi observasi desktop/mobile | Check | SERP provider | Admin/Staff | `RankingMonitorController` | Requires External Configuration |
| Search Intelligence → Competitor Analysis | Domain kompetitor dari snapshot nyata | snapshot SERP | shared keywords, ranks higher | Compare / Track / Ignore | SERP snapshot (API atau import manual) | Admin/Staff mutasi | `CompetitorIntelligenceController` | Working (butuh snapshot) |
| Search Intelligence → Search Performance | Metrik GSC + perbandingan 7/28 hari lengkap | GSC API | clicks/impr/CTR/avg position | Terapkan Filter / Sync | Google Search Console | semua role | `GscPerformanceController` | Working / GSC: Requires External Configuration |
| Reports | Laporan PDF/Excel | periode | file | Export | DB | semua role | `ReportController` | Working |
| Team & Settings | Tim, langganan, settings, verifikasi, profil | form | konfigurasi | Simpan | — | Company Admin / Admin | `CompanyWorkspaceController`, `SettingController`, dll. | Working |

## Master Admin (terpisah dari workspace)

| Menu | Purpose | Status |
|---|---|---|
| Overview, Companies, Plans, Add-ons, Billing, Audit Logs, Internal Workspace, Email Provider, Google Integration, System | Kontrol platform | Working (teruji) |
| **SERP Providers** | Registry adapter, multi-provider, credential terenkripsi, Test Connection nyata, default/cadangan, kuota harian/bulanan | Working (teruji dgn HTTP fake) / live API: Requires External Configuration |

## Temuan audit
- **Tumpang tindih**: "SEO Checker" + "Audit History" → digabung ke *Site Audit*; "Article Management" → *Pages & Content*; "GSC Performance" → *Search Performance*; "Ranking Monitor" → *Rank Tracking*.
- **Bug sidebar**: sudah diperbaiki (state route aktif ≠ state grup terbuka), diuji.
- **Kode mati**: `Keyword Monitor`/`Article Performance` tersembunyi di balik feature flag (default off), rute masih ada.
- **Master Admin Integrations**: menu `SERP Providers`, `Google Integration`, `Email Configuration`, dan `Platform Settings` kini dikelompokkan rapi di bawah **Integrations** (terpisah total dari Company Workspace).
- **Batasan yang diketahui**: halaman admin legacy (`/admin/subscriptions`, `/admin/data-management`) masih dipertahankan untuk kompatibilitas backward dengan admin internal.
