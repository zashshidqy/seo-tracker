# 14 — Testing Plan & Acceptance Matrix

## 1. Testing levels

- Unit tests: SEO rules, URL normalizer, dimensions hash, scoring service.
- Feature tests: auth, role, CRUD, import, audit request, issue workflow, OAuth callback handling.
- Integration tests: HTTP crawler menggunakan controlled test server, GSC client memakai mock, sitemap parser.
- Security tests: SSRF, redirects, XML parser, authorization, secret redaction.
- Manual UAT: SEO staff/admin menilai alur berdasarkan skenario yang disepakati.

## 2. Test cases

| ID | Skenario | Hasil yang diharapkan |
|---|---|---|
| TC-001 | Login valid | Redirect dashboard |
| TC-002 | Login salah | Ditolak tanpa membocorkan informasi |
| TC-003 | Management mengakses route admin | 403 |
| TC-004 | Tambah URL domain allowlist | Artikel tersimpan |
| TC-005 | Tambah URL domain luar | Ditolak |
| TC-006 | URL localhost/private IP | Ditolak sebelum fetch |
| TC-007 | Redirect ke private IP | Redirect diblokir |
| TC-008 | Sitemap valid | URL kandidat terimpor dan dideduplikasi |
| TC-009 | XML mengandung external entity | Tidak dieksekusi; import ditolak/aman |
| TC-010 | HTML title hilang | Check META_TITLE fail |
| TC-011 | Image dekoratif alt kosong | Tidak otomatis fail bila ditandai dekoratif |
| TC-012 | Robots noindex | Check indexability warning/fail sesuai rule |
| TC-013 | HTML terlalu besar | Respons ditolak sesuai size limit |
| TC-014 | Crawl timeout | Audit gagal/partial dengan kode aman |
| TC-015 | Focus keyword kosong | Keyword checks N/A dan coverage turun |
| TC-016 | Rule parser error | Check error, bukan fail |
| TC-017 | GSC OAuth state salah | Callback ditolak |
| TC-018 | Google user tidak punya property | Properti tidak muncul/akses gagal |
| TC-019 | GSC row duplicate sync | Logical row di-upsert, tidak duplikat |
| TC-020 | GSC empty response | Empty state, bukan otomatis angka nol |
| TC-021 | GSC 429/5xx | Retry terbatas dengan backoff |
| TC-022 | GSC 403 | Status permission error, tidak retry tanpa batas |
| TC-023 | CTR aggregation | Dihitung dari total clicks/total impressions |
| TC-024 | Audit ulang | Snapshot baru dibuat, snapshot lama tetap |
| TC-025 | Issue status berubah | History tercatat |
| TC-026 | Export PDF/Excel | Data sesuai filter dan diberi timestamp |

## 3. Scoring tests

- Total bobot rule = 100.
- Nilai score selalu 0–100 atau null.
- Coverage 0–100.
- N/A tidak dihitung sebagai fail.
- Error menurunkan coverage dan dapat membuat audit partial.
- Score dengan coverage di bawah threshold ditandai provisional.
- Scoring version disimpan.

## 4. GSC reconciliation

Pilih properti/periode uji yang disetujui. Cocokkan angka dashboard dengan GSC untuk schema dimensi dan filter yang sama. Catat perbedaan tanggal, data final/parsial, top-row limitation, dan waktu sync. Jangan menyimpulkan mismatch hanya dari dua report dengan agregasi berbeda.

## 5. Exit criteria

- Semua P0 test lulus.
- Tidak ada critical/high security finding terbuka.
- Queue dan scheduler diuji.
- Backup dan restore minimal diuji pada staging jika akses tersedia.
- UAT ditandatangani/diakui pihak perusahaan.
- Bukti screenshot dan data uji telah disamarkan.
