# 17 — Panduan Laporan Magang

## 1. Judul yang direkomendasikan

**Rancang Bangun Sistem Monitoring dan Analisis Search Engine Optimization (SEO) pada Artikel Website Berbasis Web dengan Integrasi Google Search Console API.**

Judul akhir harus disetujui dosen pembimbing dan menyesuaikan aturan kampus/perusahaan.

## 2. Tujuan laporan

Menjelaskan proses identifikasi masalah, analisis kebutuhan, perancangan, implementasi, dan pengujian SEO TRACKER secara akademik dan dapat diverifikasi.

## 3. Struktur bab

### BAB I — Pendahuluan
- Latar belakang perusahaan dan kebutuhan monitoring artikel.
- Identifikasi/rumusan masalah.
- Batasan masalah.
- Tujuan.
- Manfaat.
- Metode pelaksanaan magang.

### BAB II — Landasan Teori
- Website dan CMS WordPress.
- Search Engine Optimization.
- Metadata, heading, canonical, robots, sitemap.
- Google Search Console.
- API dan OAuth 2.0.
- Laravel, PHP, Blade, MySQL.
- UML dan ERD.
- Black-box testing.

Gunakan sumber resmi dan literatur yang benar-benar dibaca. Hindari menyalin definisi tanpa sitasi.

### BAB III — Analisis dan Perancangan
- Profil singkat perusahaan (sesuai izin).
- Proses berjalan dan permasalahan.
- Analisis kebutuhan pengguna.
- Kebutuhan fungsional/nonfungsional.
- Use case diagram.
- Activity diagram.
- Sequence diagram.
- Arsitektur sistem.
- ERD dan kamus data.
- Rancangan UI/UX.

### BAB IV — Implementasi dan Pengujian
- Lingkungan pengembangan.
- Implementasi database.
- Implementasi article management.
- Implementasi SEO crawler dan rule engine.
- Implementasi OAuth/GSC.
- Dashboard dan reporting.
- Screenshot tiap modul.
- Skenario dan hasil pengujian.
- Pembahasan hasil dan keterbatasan.

### BAB V — Penutup
- Kesimpulan berdasarkan tujuan dan hasil uji.
- Saran pengembangan.

## 4. Bukti yang dikumpulkan

- Screenshot aplikasi tanpa token/kredensial.
- Screenshot import artikel/sitemap.
- Contoh hasil audit.
- Contoh detail issue dan rekomendasi.
- Screenshot dashboard GSC dengan data yang diizinkan.
- ERD/UML final sesuai implementasi.
- Migration/schema aktual.
- Tabel pengujian dengan hasil nyata.
- Catatan UAT atau review supervisor bila tersedia.

## 5. Penjelasan sistem saat seminar

"SEO TRACKER dikembangkan untuk membantu perusahaan memantau performa pencarian artikel website sekaligus memeriksa elemen SEO halaman. Sistem mempunyai dua proses utama. Pertama, integrasi Google Search Console API untuk memperoleh metrik seperti clicks, impressions, CTR, dan average position. Kedua, SEO Checker yang mengambil halaman WordPress dan melakukan pemeriksaan berbasis aturan terhadap metadata, heading, gambar, tautan, canonical, dan indexability. Hasil audit disimpan sebagai riwayat dan ditampilkan bersama data performa agar staf dapat menentukan prioritas tindak lanjut. Skor SEO yang ditampilkan merupakan skor internal berdasarkan aturan aplikasi, bukan skor resmi Google dan bukan jaminan ranking."

## 6. Penjelasan batasan secara akademik

- GSC dapat memiliki keterlambatan dan batasan jumlah baris.
- SEO checker berbasis HTML tidak selalu melihat konten yang baru muncul setelah JavaScript berjalan.
- Pemeriksaan rule tidak menilai keseluruhan mutu editorial atau semua faktor ranking.
- SEO Score merupakan indikator internal; validitasnya bergantung pada definisi rule yang transparan.
- Keberhasilan implementasi dinilai dari kesesuaian fungsi dan hasil pengujian, bukan klaim kenaikan ranking.

## 7. Template tabel pengujian

| No | Fitur | Skenario | Expected result | Actual result | Status |
|---|---|---|---|---|---|
| 1 | Login | Kredensial valid | Masuk dashboard | Isi setelah tes | Pass/Fail |
| 2 | Article | URL domain valid | Artikel tersimpan | Isi setelah tes | Pass/Fail |
| 3 | SEO audit | Artikel tanpa title | Issue title terdeteksi | Isi setelah tes | Pass/Fail |
| 4 | GSC | Sync properti berizin | Data tersimpan | Isi setelah tes | Pass/Fail |

## 8. Etika dan kerahasiaan

Minta izin untuk menampilkan nama perusahaan, domain, query pencarian, screenshot dashboard, atau data internal. Samarkan email, token, customer information, dan informasi yang tidak dibutuhkan. Jangan mengarang hasil implementasi, angka performa, atau hasil testing.
