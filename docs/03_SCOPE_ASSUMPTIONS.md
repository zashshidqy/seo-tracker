# 03 — Scope, Assumptions, Constraints & Risks

## 1. Fakta yang telah dikonfirmasi

- Website perusahaan menggunakan WordPress.
- Pengguna menyatakan sudah memiliki akses Google Search Console.
- Aplikasi yang akan dibuat bernama SEO TRACKER.
- UI/UX diinginkan menggunakan Neobrutalism.
- Stack baseline: Laravel 13, Blade, Bootstrap 5 + custom CSS, MySQL.

## 2. Asumsi kerja yang harus divalidasi

- Artikel yang diaudit dapat diakses secara publik melalui HTTP/HTTPS.
- Akun Google yang menghubungkan aplikasi memiliki izin pada properti Search Console perusahaan.
- MVP menggunakan satu properti GSC aktif.
- Tidak diperlukan akses admin WordPress untuk audit publik dan sitemap.
- Input focus keyword dapat dilakukan oleh staf.
- Aplikasi hanya dipakai internal perusahaan.

## 3. Belum diketahui

- Domain WordPress dan variasi www/non-www.
- Sitemap aktual (WordPress core, Yoast, Rank Math, atau lainnya).
- Jumlah URL artikel dan frekuensi audit.
- Apakah akun GSC yang dimiliki adalah akun perusahaan atau akun individu.
- Lingkungan development dan server deployment.
- Kebijakan perusahaan untuk penyimpanan data dan retensi.
- Pengguna dan role final.

## 4. Out of scope MVP

- Edit/publish/delete konten WordPress dari SEO TRACKER.
- Bypass robots.txt, login wall, WAF, atau pembatasan akses website.
- Scraping situs pihak ketiga yang bukan domain terotorisasi.
- Rank tracking otomatis per keyword di luar data GSC.
- Crawling JavaScript-rendered app menggunakan headless browser.
- AI content writing atau auto-optimization.
- Audit performa mendalam tanpa integrasi alat khusus.

## 5. Risiko dan mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Sitemap berubah | Import tidak menemukan URL | Konfigurasi sitemap dan dukung sitemap index |
| GSC data tertunda | Dashboard tampak tidak terbaru | Tampilkan tanggal data dan last sync |
| OAuth ditolak/revoked | Data tidak dapat disinkronkan | UI reconnect dan log status aman |
| API quota | Sync gagal/parsial | Pagination, batch, retry backoff, sync delta |
| SSRF crawler | Akses jaringan internal | Allowlist, DNS/IP validation, redirect revalidation |
| HTML berbeda karena plugin/theme | Check tidak konsisten | Parser toleran, tests terhadap sampel HTML |
| Skor disalahartikan | Keputusan optimasi keliru | Label internal score dan jelaskan rule/coverage |
| Artikel sangat banyak | Job lama dan beban website | Queue, throttle per host, batch limit |
| Data dimensi GSC tercampur | Grafik salah | Simpan schema dimensi dan report type |

## 6. Change control

Perubahan fitur atau bobot score setelah pengembangan dimulai harus dicatat di `CHANGELOG.md` atau issue tracker, termasuk alasan dan dampaknya pada data lama. Perubahan scoring tidak boleh mengubah snapshot audit historis tanpa menjalankan audit baru.
