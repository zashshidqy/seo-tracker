# 07 — UML & Process Diagrams

Diagram Mermaid tersedia di folder `diagrams/` dan dapat diedit. Diagram ini merupakan rancangan proses, bukan bukti implementasi.

## 1. Use Case

Aktor:
- Administrator
- SEO Staff
- Management
- Google OAuth/API (sistem eksternal)
- WordPress Website (sistem eksternal)

Use case utama: login, kelola pengguna, kelola artikel, import sitemap, jalankan audit, lihat audit history, kelola issue, hubungkan Google, sinkronisasi GSC, lihat performance, export laporan, kelola pengaturan.

## 2. Activity — SEO Audit

Mulai → pilih artikel → validasi role → validasi host allowlist → queue job → cek robots dan keamanan tujuan → fetch halaman → parse → jalankan rules → hitung score/coverage → simpan snapshot → buat issue → selesai atau partial/fail.

## 3. Sequence — OAuth GSC

Browser → Laravel → Google OAuth → callback Laravel → token endpoint Google → simpan token terenkripsi → Sites API → tampilkan daftar properti → simpan property pilihan.

## 4. Sequence — GSC Sync

Pengguna → Laravel → dispatch job → Search Analytics API → pagination → transform dan hash row → upsert → update sync run → dashboard.

## 5. Sequence — Sitemap Import

Pengguna → Laravel → queue job → fetch sitemap → parse index/urlset → validate host dan URL → normalize/deduplicate → upsert articles → import summary.

File diagram: `diagrams/use-case.mmd`, `diagrams/activity-seo-audit.mmd`, `diagrams/sequence-gsc-oauth.mmd`, `diagrams/sequence-gsc-sync.mmd`, `diagrams/activity-sitemap-import.mmd`.
