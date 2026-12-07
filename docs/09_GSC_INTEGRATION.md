# 09 — Google Search Console Integration

## 1. Tujuan

Mengambil data performa website yang tersedia pada Google Search Console melalui API resmi.

## 2. Prasyarat

- Google Cloud project dibuat oleh pihak yang berwenang.
- Search Console API diaktifkan.
- OAuth consent screen dikonfigurasi.
- OAuth Web Client ID/Secret dibuat.
- Callback URL didaftarkan persis.
- Akun Google yang digunakan memiliki akses pada properti perusahaan.

Scope minimum untuk membaca data: `https://www.googleapis.com/auth/webmasters.readonly`.

## 3. OAuth flow

1. Browser membuka `/google/connect`.
2. Laravel membuat `state` acak dan menyimpannya dalam session.
3. Laravel mengarahkan ke Google OAuth dengan scope read-only dan kebutuhan offline access bila refresh token diperlukan.
4. Google mengembalikan authorization code dan state ke callback.
5. Laravel memvalidasi state terhadap session.
6. Laravel menukar code dengan token di server.
7. Token dienkripsi sebelum disimpan.
8. Laravel memanggil Sites API.
9. Pengguna memilih properti persis sesuai `siteUrl` API.
10. Koneksi diuji dengan query sederhana.

Jangan meminta atau menyimpan password Google. Jangan mengirim token ke browser. Periksa persyaratan consent/verification Google sesuai jenis aplikasi dan tipe pengguna yang benar-benar dipakai.

## 4. Property format

Search Console dapat mengembalikan properti URL-prefix seperti `https://www.example.com/` atau Domain property seperti `sc-domain:example.com`. Simpan string property sebagaimana dikembalikan API; jangan mengubahnya menjadi URL lain.

## 5. Search Analytics query

Endpoint resmi:

`POST https://www.googleapis.com/webmasters/v3/sites/{siteUrl}/searchAnalytics/query`

Request menggunakan `startDate`, `endDate`, optional `dimensions`, optional `dimensionFilterGroups`, `type`, `aggregationType`, `rowLimit`, `startRow`, dan optional `dataState` sesuai dukungan API.

- Gunakan `type`, bukan field lama `searchType` yang deprecated.
- Dimensi umum: `date`, `page`, `query`, `country`, `device`, `searchAppearance`.
- Kombinasi dimensi menentukan grouping row.
- `rowLimit` maksimum 25.000 per request sesuai dokumentasi yang dirujuk; paginate dengan `startRow` bila dibutuhkan.
- Search Analytics API dapat tidak mengembalikan seluruh data row karena batas internal dan memprioritaskan row utama. Jangan menjanjikan data query lengkap.
- Hari tanpa data dapat tidak muncul sebagai row ketika dimensi `date` digunakan.

## 6. Report design

Jangan menyatukan seluruh dimensi ke satu tabel UI tanpa konteks. Gunakan report preset yang eksplisit, misalnya:

- Daily overview: `date`.
- Page performance: `page`.
- Query performance: `query`.
- Device performance: `device`.
- Country performance: `country`.
- Page by device: `page, device`.

Setiap sync run menyimpan `dimension_schema` dan `report_type`. Setiap performance row menyimpan nilai dimensions sesuai schema.

## 7. Date handling

Dokumentasi Search Analytics API menyebut tanggal request menggunakan Pacific Time (PT). Aplikasi boleh menggunakan Asia/Jakarta untuk UI umum, tetapi tanggal yang dikirim/diterima GSC harus mengikuti definisi API. Jangan menggeser tanggal GSC secara manual ke WIB tanpa definisi yang benar. Tampilkan periode sebagai tanggal report GSC.

## 8. Metric handling

- Clicks dan impressions dapat dijumlahkan pada agregasi yang dimensinya kompatibel.
- CTR agregat dihitung ulang dari `total clicks / total impressions`, bukan rata-rata sederhana CTR per row.
- Average position tidak dijumlahkan. Jika menggabungkan row, gunakan impressions-weighted average sebagai pendekatan dari row yang tersedia dan jelaskan bahwa hasil tersebut dapat terpengaruh pembatasan/truncation API. Utamakan hasil agregat API yang diminta dengan grouping yang sesuai.
- Jangan membandingkan dua report yang berbeda dimension schema tanpa normalisasi.

## 9. Sync strategy

- Sediakan manual sync.
- Scheduler mengatur sync berkala setelah data tersedia.
- Re-sync rentang terbaru untuk mengakomodasi perubahan data GSC.
- Pagination memakai `startRow`.
- Upsert dengan logical unique key.
- Gunakan retry exponential backoff untuk transient error dan 429/5xx, dengan batas maksimum.
- Jangan retry tanpa batas untuk 401/403/property permission.
- Simpan sync run, row count, status, dan pesan error aman.

## 10. Dashboard states

Bedakan:
- Data tersedia.
- API berhasil tetapi row kosong.
- Data belum tersedia/final.
- Belum pernah sync.
- Sync berjalan.
- Sync gagal.
- Akses Google dicabut.

Jangan mengganti keadaan di atas menjadi angka nol secara otomatis.

## 11. Disconnect

Disconnect menghapus token lokal terenkripsi dan menandai koneksi putus. Bila kebijakan memerlukan pencabutan grant Google, lakukan revoke sesuai mekanisme Google dan konfirmasi kepada pengguna. Riwayat data GSC yang telah tersimpan mengikuti kebijakan retensi perusahaan.
