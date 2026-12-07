# 15 — Implementation Plan

## 1. Strategi

Bangun secara bertahap. Setiap sprint menghasilkan fitur yang dapat dijalankan, diuji, dan direview. Hindari membuat seluruh aplikasi dalam satu instruksi besar.

## 2. Sprint plan

### Sprint 0 — Project setup & decisions
Deliverables: repository, Laravel 13, PHP >=8.3, MySQL connection, environment example, README, coding conventions.
Acceptance: app berjalan lokal, migration standar berhasil, secret tidak masuk Git.

### Sprint 1 — Authentication & roles
Deliverables: login/logout, role middleware/policies, seed admin dev, layout base.
Acceptance: akses diuji per role.

### Sprint 2 — Article Management
Deliverables: CRUD artikel, normalizer, domain allowlist, CSV import, search/filter.
Acceptance: URL duplikat ditangani, host luar ditolak.

### Sprint 3 — Sitemap import
Deliverables: sitemap URL settings, safe XML parser, sitemap index support, import summary.
Acceptance: batas ukuran/depth/count dan host check berjalan.

### Sprint 4 — Neobrutalism UI foundation
Deliverables: sidebar, topbar, buttons, forms, tables, cards, status labels, responsive breakpoints.
Acceptance: component consistency, keyboard focus, responsive QA.

### Sprint 5 — SEO crawler & parser
Deliverables: safe HTTP fetcher, robots policy, redirect checks, response limits, DOM parser.
Acceptance: controlled test fixtures dan SSRF tests lulus.

### Sprint 6 — SEO rule engine & scoring
Deliverables: modular rules, weighting, score/coverage, scoring version, audit snapshots.
Acceptance: unit tests untuk setiap kategori dan total bobot.

### Sprint 7 — SEO Issues & history
Deliverables: issues, status workflow, issue histories, audit compare.
Acceptance: audit lama tidak berubah ketika issue status diperbarui.

### Sprint 8 — GSC OAuth & property selection
Deliverables: Google Cloud setup guide, OAuth callback, token encryption, Sites API property list.
Acceptance: OAuth state, permission, reconnect, disconnect diuji.

### Sprint 9 — GSC sync & performance
Deliverables: Search Analytics queries, report presets, pagination, row hashing/upsert, sync logs, dashboard.
Acceptance: dimensi tidak bercampur, duplicate sync tidak menggandakan data.

### Sprint 10 — Reporting & automation
Deliverables: PDF/Excel, scheduled sync, queue monitoring, exports.
Acceptance: hasil laporan sesuai filter dan data sumber.

### Sprint 11 — Hardening & documentation
Deliverables: security test, UAT, bug fix, deployment, user guide, report evidence.
Acceptance: semua P0 criteria lulus.

## 3. Definition of Done

Sebuah task selesai hanya jika:
- kode sesuai pola proyek;
- validasi dan authorization tersedia;
- happy path dan failure path ditangani;
- tests relevan lulus;
- tidak ada secret/log sensitif;
- UI mempunyai loading/empty/error state;
- dokumentasi diperbarui;
- bukti kerja dapat ditinjau.

## 4. Rekomendasi pembagian kerja AI agent

Agent dapat membantu implementasi, tetapi pengguna tetap menjalankan aplikasi, meninjau diff, memeriksa migrasi, dan menguji hasil. Berikan agent satu sprint atau satu task terukur. Jangan pernah menempel OAuth secret atau data perusahaan yang sensitif ke prompt.
