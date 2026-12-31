# ADR-002: Pemisahan Customer Workspace vs Master Admin Control Plane

**Status:** Accepted  
**Tanggal:** 31 Desember 2026  
**Konteks:** Evaluasi Pemisahan Frontend, Backend, dan Master Admin (Phase 2)

## Kondisi Saat Ini
Aplikasi melayani dua audiens dengan batas otorisasi yang sangat berbeda:
1. **Customer Workspace** (Company Owner/Admin, Management, SEO Staff, Viewer) dengan layout `layouts/app.blade.php` dan navigasi 6 grup berbasis tujuan.
2. **Master Admin Console** (`/master-admin/*`) dengan layout terpisah `layouts/master-admin.blade.php`, middleware `master-admin` (`EnsureMasterAdmin`), dan least-privilege `platform_role` (`platform_admin`, `support_agent`, `billing_support`, `technical_support`).

## Perbandingan Opsi Arsitektur
| Kriteria | Integrated (1 App) | Modular Monolith + Strict Boundary (Dipilih) | Separate FE/BE Deploy | Multi-App |
|---|---|---|---|---|
| Keamanan & Isolasi | Sedang | **Tinggi** (middleware + policy + separate layout + encrypted server secrets) | Tinggi | Sangat Tinggi |
| Kompleksitas Deploy | Rendah | **Rendah–Sedang** | Tinggi | Sangat Tinggi |
| Biaya Infrastruktur | Rendah | **Rendah** | Tinggi | Sangat Tinggi |
| Maintainability | Tinggi | **Tinggi** | Sedang | Rendah |

## Keputusan
Mempertahankan **single deployable Modular Monolith** dengan **hard security boundary di backend** antara Customer Workspace dan Master Admin Console (tidak memecah menjadi 2 repository atau 2 server tanpa skala traffic yang menuntutnya).

## Aturan Pemisahan Wajib
- **Backend** memegang seluruh otorisasi, isolasi `company_id`, billing/entitlement, kredensial API terenkripsi, risk scoring IP, dan audit logging.
- **Frontend** hanya menerima DTO/view data yang diizinkan untuk aktor aktif; **tidak pernah** menerima private key, API secret, password DB, atau internal support notes.
- Tidak ada `Company Admin` yang otomatis menjadi `Master Admin`; seluruh akses support terhadap workspace pelanggan wajib melalui Controlled Support Mode beralasan dan tercatat di `activity_logs`.
