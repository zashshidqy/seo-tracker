# 00 — Project Overview

## 1. Identitas proyek

- **Nama:** SEO TRACKER
- **Subjudul:** Google Search Performance & Article SEO Audit System
- **Jenis:** Aplikasi web internal perusahaan
- **Website target:** WordPress
- **Pengguna:** Administrator, SEO Staff, Management
- **Tujuan akademik:** proyek rancang bangun sistem monitoring dan analisis SEO artikel website.

## 2. Pernyataan masalah

Perusahaan memerlukan cara terpusat untuk melihat performa pencarian artikel dan memeriksa elemen SEO halaman. Data kinerja dari Google Search Console dan pemeriksaan teknis halaman sering berada di tempat yang berbeda, sehingga staf perlu berpindah alat untuk menemukan artikel yang perlu diperbaiki.

## 3. Solusi

SEO TRACKER menyatukan dua proses:

1. **Search Performance Monitoring:** membaca clicks, impressions, CTR, dan average position dari GSC.
2. **Rule-based SEO Audit:** mengambil halaman publik WordPress dan memeriksa metadata, heading, gambar, tautan, canonical, robots directive, status HTTP, serta sitemap.

Hasil keduanya ditampilkan pada satu dashboard, tetapi tetap dipisahkan secara konseptual dan di database.

## 4. Sasaran MVP

- Login dan role pengguna.
- Daftar artikel dari input manual, CSV, dan sitemap.
- Audit SEO satu artikel dan batch terbatas.
- Hasil audit, skor, daftar issue, dan riwayat audit.
- OAuth Google dan pemilihan properti GSC.
- Sinkronisasi data GSC dan dashboard performa dasar.
- Export laporan PDF/Excel setelah modul inti stabil.
- UI responsif dengan Neobrutalism yang konsisten.

## 5. Bukan tujuan MVP

- Menjamin kenaikan posisi Google.
- Menghitung ranking aktual untuk setiap keyword secara real-time.
- Menulis atau menerbitkan artikel ke WordPress.
- Menggantikan plugin SEO WordPress.
- Melakukan audit backlink berskala luas.
- Menjalankan browser headless untuk merender seluruh JavaScript.
- Menggunakan AI generatif untuk menentukan skor.

## 6. Metrik keberhasilan proyek

- Pengguna dapat mengelola URL artikel yang diizinkan.
- Audit menyimpan snapshot dan hasil pemeriksaan yang dapat dijelaskan.
- Sistem hanya melakukan crawling ke domain allowlist.
- Akun Google yang berwenang dapat menghubungkan properti GSC.
- Dashboard menyajikan data GSC sesuai rentang tanggal dan dimensi.
- Sinkronisasi ulang tidak menggandakan baris data.
- Pengguna dapat menelusuri issue dan riwayat.
- Pengujian fungsional dan keamanan inti terdokumentasi.

## 7. Prinsip interpretasi data

| Data | Asal | Interpretasi |
|---|---|---|
| Clicks | Google Search Console | Klik dari hasil Google Search sesuai tipe pencarian yang dipilih |
| Impressions | Google Search Console | Tampilan dalam hasil pencarian sesuai definisi Google |
| CTR | Google Search Console | Perbandingan klik terhadap impression; tampilkan sebagai persentase |
| Average position | Google Search Console | Rata-rata posisi sesuai agregasi Google; bukan posisi tetap setiap pencarian |
| SEO Score | Aturan internal aplikasi | Indikator hasil pemeriksaan halaman, bukan metrik Google |
| SEO Issues | Aturan internal aplikasi | Daftar temuan yang perlu ditinjau manusia |

## 8. Keputusan yang belum boleh diasumsikan

Domain perusahaan, struktur sitemap, jumlah artikel, jumlah akun, detail hosting, kebijakan retensi, dan jadwal sinkronisasi belum diberikan. Semua nilai tersebut harus dikonfigurasi setelah konfirmasi perusahaan.
