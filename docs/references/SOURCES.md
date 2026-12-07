# Referensi Teknis Resmi

Tanggal pemeriksaan referensi: **7 Desember 2026**.

1. **Laravel 13 — Deployment / Server Requirements**  
   https://laravel.com/php/docs/deployment  
   Referensi kebutuhan server Laravel 13; dokumentasi menyebut PHP >= 8.3 dan ekstensi yang diperlukan.

2. **Google Search Console API — Sites: list**  
   https://developers.google.com/webmaster-tools/v1/sites/list  
   Referensi untuk daftar properti yang dapat diakses akun OAuth dan scope `webmasters.readonly`.

3. **Google Search Console API — Search Analytics: query**  
   https://developers.google.com/webmaster-tools/v1/searchanalytics/query  
   Referensi request body, `type`, dimensions, `rowLimit`, `startRow`, data state, dan parameter tanggal.

4. **Google Search Console API — Search Analytics**  
   https://developers.google.com/webmaster-tools/v1/searchanalytics  
   Referensi batasan bahwa API tidak menjamin seluruh baris tersedia dan perilaku row/date.

5. **Google OAuth 2.0 Scopes**  
   https://developers.google.com/identity/protocols/oauth2/scopes  
   Referensi daftar scope OAuth dan catatan consent/verification.

6. **WordPress — XML Sitemaps**  
   https://wordpress.org/documentation/article/xml-sitemaps/  
   Referensi sitemap bawaan WordPress. Instalasi dengan plugin SEO dapat menggunakan sitemap URL yang berbeda.

## Catatan

Dokumentasi ini menggunakan referensi resmi sebagai dasar rancangan, tetapi implementasi tetap harus diuji terhadap versi library, konfigurasi Google Cloud, properti Search Console, struktur WordPress, dan environment yang benar-benar digunakan. Kebijakan Google dan versi package dapat berubah; verifikasi ulang sebelum production.
