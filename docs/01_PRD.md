# 01 — Product Requirements Document (PRD)

**Versi:** 1.0 | **Status:** Baseline

## 1. Latar belakang

Website WordPress perusahaan memerlukan monitoring performa pencarian dan pemeriksaan SEO halaman yang konsisten. SEO TRACKER dikembangkan sebagai aplikasi internal agar tim dapat mengelola URL artikel, melihat performa GSC, menjalankan pemeriksaan SEO, mengatur prioritas perbaikan, dan menghasilkan laporan.

## 2. Tujuan produk

1. Menggabungkan pemantauan performa GSC dan audit SEO halaman dalam satu aplikasi.
2. Mengurangi pemeriksaan manual berulang terhadap elemen SEO dasar.
3. Menyediakan riwayat yang dapat dibandingkan.
4. Membantu staf menentukan artikel yang perlu ditinjau.
5. Menyediakan data dan bukti yang dapat digunakan dalam laporan perusahaan.

## 3. Persona dan hak akses

### Administrator
Mengelola pengguna, koneksi Google, domain allowlist, pengaturan sistem, serta seluruh data.

### SEO Staff
Mengelola artikel, menjalankan audit, memantau performa GSC, mengelola issue, dan membuat laporan.

### Management
Melihat dashboard, performa, ringkasan audit, dan laporan; tidak mengubah konfigurasi atau data operasional.

MVP menggunakan role sederhana (`admin`, `seo_staff`, `management`). Bila kelak dibutuhkan permission granular, gunakan kebijakan Laravel atau package permission setelah kebutuhan disepakati.

## 4. Ruang lingkup fitur

### 4.1 Authentication & User Management
- Login dan logout.
- Profil pengguna.
- Pengelolaan pengguna oleh admin.
- Role-based authorization.
- Akun nonaktif tidak boleh login.

### 4.2 Article Management
- Tambah/edit/arsip artikel.
- Input URL manual.
- Import CSV.
- Import sitemap WordPress.
- Simpan judul, URL, focus keyword opsional, sumber import, status aktif, dan pencatat.
- Cegah duplikasi URL setelah normalisasi.
- Tampilkan status dan tanggal audit terakhir.

### 4.3 SEO Checker
- Antrikan audit.
- Fetch halaman dengan batas timeout/ukuran.
- Parse HTML.
- Jalankan rules.
- Hitung score dan coverage.
- Simpan audit snapshot dan detail checks.
- Buat issue berdasarkan temuan.
- Tampilkan status proses, termasuk partial/error.

### 4.4 GSC Connection
- OAuth 2.0.
- Daftar properti yang dapat diakses akun Google.
- Pilih satu properti aktif untuk MVP.
- Test connection.
- Disconnect dan hapus token lokal.
- Catat status token dan sinkronisasi tanpa menampilkan rahasia.

### 4.5 GSC Performance
- Filter tanggal, page, query, device, country, search type.
- Kartu clicks, impressions, CTR, average position.
- Grafik tren harian.
- Tabel performa halaman dan query.
- Perbandingan periode.
- Penanda data terakhir dan status sinkronisasi.

### 4.6 SEO Issues
- Kategori dan severity.
- Status Open, In Progress, Resolved, Ignored.
- Keterangan dan rekomendasi.
- Riwayat status dan catatan staf.

### 4.7 Audit History
- Simpan seluruh snapshot.
- Lihat detail tiap audit.
- Bandingkan skor dan checks antar audit.
- Audit sebelumnya tidak tertimpa.

### 4.8 Reporting
- Filter berdasarkan periode dan artikel.
- Export PDF dan Excel.
- Sertakan timestamp, sumber data, dan catatan bahwa score internal bukan skor resmi Google.

### 4.9 Settings
- Domain allowlist.
- Sitemap URL.
- Batas crawl dan concurrency.
- Jadwal sinkronisasi.
- Pengaturan dasar.

## 5. Prioritas

| Prioritas | Fitur |
|---|---|
| P0 | Login, role, article CRUD, allowlist, SEO audit dasar, history |
| P0 | GSC OAuth, property selection, sync, performance summary |
| P1 | Sitemap/CSV import, SEO issue workflow, audit comparison |
| P1 | Report PDF/Excel, scheduled sync |
| P2 | WordPress REST API metadata import, multi-property, advanced monitoring |
| P2 | Integrasi Lighthouse/Core Web Vitals, hanya jika sumber dan batasan telah ditetapkan |

## 6. User stories

- Sebagai SEO Staff, saya ingin menambahkan URL artikel agar dapat diaudit.
- Sebagai SEO Staff, saya ingin mengimpor sitemap agar tidak memasukkan URL satu per satu.
- Sebagai SEO Staff, saya ingin melihat hasil tiap pemeriksaan agar tahu alasan score.
- Sebagai SEO Staff, saya ingin mengubah status issue setelah perbaikan dilakukan.
- Sebagai SEO Staff, saya ingin melihat clicks dan impressions per artikel.
- Sebagai Admin, saya ingin membatasi crawler hanya pada domain perusahaan.
- Sebagai Admin, saya ingin menghubungkan Google melalui OAuth tanpa memberikan password kepada aplikasi.
- Sebagai Management, saya ingin melihat ringkasan tanpa dapat mengubah data.

## 7. KPI produk (bukan KPI ranking)

- Persentase artikel terdaftar yang sudah diaudit.
- Jumlah audit berhasil/parsial/gagal.
- Jumlah issue terbuka per severity.
- Waktu sinkronisasi terakhir.
- Persentase sinkronisasi berhasil.
- Jumlah artikel dengan data GSC tersedia.

## 8. Kriteria penerimaan produk

MVP diterima bila alur utama dari input artikel → audit → issue/history dan OAuth → sync GSC → performance dashboard berjalan, hasil dapat ditelusuri, akses dibatasi dengan role, dan kontrol keamanan crawler diuji.
