# SEO TRACKER — Documentation Pack

**Versi:** 1.0  
**Tanggal:** 7 Desember 2026  
**Status:** Baseline spesifikasi untuk pengembangan dan laporan magang  
**Target website:** WordPress  
**Sumber performa pencarian:** Google Search Console API

## Ringkasan

SEO TRACKER adalah aplikasi internal berbasis web untuk (1) memantau performa pencarian website perusahaan melalui Google Search Console (GSC), dan (2) menjalankan pemeriksaan SEO berbasis aturan terhadap halaman artikel WordPress yang diizinkan.

Aplikasi tidak perlu dipasang sebagai plugin WordPress. Laravel mengakses halaman publik dan sitemap WordPress melalui HTTP, sementara data performa pencarian diambil dari GSC API setelah akun Google yang berwenang menyelesaikan OAuth.

## Isi paket

| File | Isi |
|---|---|
| `00_PROJECT_OVERVIEW.md` | Ringkasan, tujuan, keputusan arsitektur |
| `01_PRD.md` | Product Requirements Document |
| `02_SRS.md` | Software Requirements Specification |
| `03_SCOPE_ASSUMPTIONS.md` | Scope, asumsi, batasan, risiko |
| `04_ARCHITECTURE.md` | Arsitektur sistem dan alur data |
| `05_ERD.md` | ERD dan relasi tabel |
| `06_DATABASE_DICTIONARY.md` | Kamus data, kolom, constraint, indeks |
| `07_UML_DIAGRAMS.md` | Use case, activity, sequence, state diagram |
| `08_SEO_RULES.md` | SEO checks, bobot, rumus skor |
| `09_GSC_INTEGRATION.md` | OAuth, GSC API, sinkronisasi |
| `10_WORDPRESS_INTEGRATION.md` | Sitemap, crawler, import artikel |
| `11_UI_UX_GUIDELINE.md` | Design system Neobrutalism |
| `12_SECURITY_AND_PRIVACY.md` | Threat model dan kontrol keamanan |
| `13_API_ROUTE_SPEC.md` | Route, request, response, permission |
| `14_TESTING_PLAN.md` | Test plan dan acceptance criteria |
| `15_IMPLEMENTATION_PLAN.md` | Sprint, deliverables, Definition of Done |
| `16_AGENTS.md` | Instruksi kerja AI coding agent |
| `17_REPORT_GUIDE.md` | Struktur dan panduan laporan magang |
| `18_DEVELOPMENT_SETUP.md` | Setup lokal dan dependency |
| `19_DEPLOYMENT_CHECKLIST.md` | Checklist staging dan production |
| `20_GLOSSARY.md` | Glosarium istilah |
| `diagrams/` | Sumber diagram Mermaid yang bisa diedit |
| `references/SOURCES.md` | Referensi teknis resmi |

## Cara menggunakan

1. Baca `00_PROJECT_OVERVIEW.md`, `01_PRD.md`, dan `02_SRS.md` untuk memahami kebutuhan.
2. Baca `04_ARCHITECTURE.md`, `05_ERD.md`, dan `06_DATABASE_DICTIONARY.md` sebelum membuat migration.
3. Gunakan `16_AGENTS.md` sebagai aturan umum AI coding agent.
4. Jalankan sprint sesuai `15_IMPLEMENTATION_PLAN.md`. Jangan meminta agent membangun semua modul sekaligus.
5. Catat hasil pengujian yang benar-benar dijalankan untuk laporan magang. Jangan mengklaim fitur lulus sebelum diuji.

## Keputusan baseline

- Aplikasi terpisah dari WordPress; tidak mengubah konten WordPress.
- Backend: Laravel 13; PHP minimal 8.3.
- Frontend: Blade, Bootstrap 5 sebagai komponen dasar, custom CSS Neobrutalism.
- Database: MySQL.
- Tidak menggunakan React, microservices, atau AI generatif pada MVP.
- GSC menggunakan OAuth 2.0 dengan scope `webmasters.readonly`.
- SEO Score adalah skor internal berbasis aturan, bukan skor resmi Google dan bukan prediksi ranking.
- Crawling dibatasi ke domain yang dikonfigurasi dan disetujui.
- Data GSC dan hasil SEO audit disimpan sebagai dua jenis data yang berbeda.

## Hal yang masih perlu diisi oleh pemilik proyek

- `[COMPANY_NAME]`: nama perusahaan.
- `[WEBSITE_DOMAIN]`: domain WordPress resmi.
- `[SITEMAP_URL]`: sitemap yang benar-benar digunakan.
- `[GSC_PROPERTY]`: nilai properti GSC persis seperti yang dikembalikan API.
- `[GOOGLE_OAUTH_CLIENT_ID]` dan secret: dikelola secara privat di Google Cloud Console / environment.
- Detail server, jadwal sinkronisasi, retention data, dan kebijakan internal perusahaan.

Jangan memasukkan password, OAuth client secret, access token, atau refresh token ke dokumentasi, repository, screenshot laporan, atau prompt AI agent.
