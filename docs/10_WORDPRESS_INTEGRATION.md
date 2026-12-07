# 10 — WordPress Integration & Crawling

## 1. Keputusan integrasi

MVP tidak memerlukan plugin WordPress. SEO TRACKER membaca halaman publik dan sitemap WordPress melalui HTTP. WordPress REST API adalah opsi lanjutan untuk metadata terstruktur, bukan syarat audit HTML dasar.

## 2. Sumber URL

Prioritas sumber:
1. Sitemap URL yang dikonfigurasi dan diverifikasi.
2. Sitemap index yang menunjuk sitemap artikel.
3. Input URL manual.
4. CSV.

WordPress core sering menyediakan `/wp-sitemap.xml`; plugin SEO dapat menggunakan bentuk seperti `/sitemap_index.xml`. Jangan hardcode asumsi: admin harus mengonfirmasi endpoint sitemap aktual dari website perusahaan atau `robots.txt`.

## 3. Sitemap parser

- Mendukung sitemap index dan urlset.
- Validasi XML dengan parser yang aman; nonaktifkan external entities/XXE.
- Batasi jumlah sitemap anak, kedalaman, jumlah URL, ukuran body, dan waktu proses.
- Ikuti URL sitemap hanya jika host termasuk allowlist atau disetujui eksplisit.
- Ambil `loc`; `lastmod` opsional.
- Deduplicate setelah normalisasi.
- Simpan source `sitemap`.
- Jangan memasukkan otomatis semua tag/category/author/archive/media URL sebagai artikel tanpa kebijakan.
- Berikan preview dan ringkasan import: imported, skipped duplicate, invalid, unsupported, failed.

## 4. Article discovery rules

MVP default menganggap URL dari sitemap yang disetujui sebagai kandidat, bukan pasti artikel. Staf dapat memilih jenis konten/URL yang akan disimpan. Hindari mengambil feed, pagination, tag, kategori, author archive, attachment page, search result, dan URL parameterized kecuali perusahaan menghendaki.

## 5. HTTP crawler

Kontrol minimum:
- HTTPS diutamakan.
- User-Agent yang mengidentifikasi aplikasi dan kontak internal yang dapat dikonfigurasi.
- Connect/read timeout.
- Maksimum redirect.
- Maksimum ukuran respons.
- Maksimum concurrent request per host.
- Crawl delay/rate limit.
- Hanya HTML/XHTML yang diproses.
- Validasi URL redirect dan DNS/IP setiap hop.
- Block localhost, private, loopback, link-local, multicast, reserved, dan metadata endpoints.
- Lindungi DNS rebinding dengan memastikan koneksi benar-benar menuju IP yang telah divalidasi (gunakan HTTP client/proxy config yang mendukung pinning atau pendekatan setara).
- Tidak mengikuti URL menuju host luar allowlist.
- Respect robots.txt dan tidak mencoba melewati login/WAF/pembatasan akses.

## 6. URL normalization

- Trim whitespace.
- Parse scheme/host.
- Normalize scheme/host casing.
- Drop default ports.
- Remove fragment.
- Standardize trailing slash sesuai konfigurasi.
- Jangan menghapus query parameter tanpa allowlist parameter tracking yang telah disepakati.
- Jangan mengikuti canonical sebagai URL baru di luar allowlist.

## 7. HTML parser

Ekstrak:
- title.
- meta description.
- meta robots.
- X-Robots-Tag dari response headers.
- canonical.
- H1/H2/H3.
- main/article content heuristic.
- img alt/width/height.
- internal/external anchors.
- Open Graph basics.
- URL final, HTTP status, content type.

Parser harus toleran pada HTML WordPress dengan theme dan plugin berbeda. Bila terdapat beberapa kandidat main content atau parsing gagal, catat confidence/partial status.

## 8. WordPress REST API (future)

Dapat digunakan untuk mengimpor judul, slug, tanggal publikasi, status, kategori, dan post type. Akses API harus sesuai izin. Jangan meminta application password kecuali memang disetujui admin dan dibutuhkan. Simpan rahasia secara aman dan batasi permission. REST API bukan pengganti fetch halaman untuk memeriksa HTML publik.

## 9. Batasan

- Konten yang dirender hanya melalui JavaScript mungkin tidak terlihat oleh fetch HTML sederhana.
- Caching/CDN dapat memberi respons berbeda.
- Plugin/theme dapat menghasilkan metadata berulang atau tidak konsisten.
- Robots.txt dan noindex mempunyai fungsi berbeda: robots.txt mengatur crawling; noindex adalah instruksi indexability yang bisa ditemukan saat halaman di-crawl.
