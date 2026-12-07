# 19 — Deployment Checklist

## 1. Environment

- [ ] PHP >= 8.3 dan ekstensi yang dibutuhkan.
- [ ] Database MySQL production.
- [ ] APP_ENV=production.
- [ ] APP_DEBUG=false.
- [ ] APP_KEY diset dan disimpan aman.
- [ ] HTTPS aktif.
- [ ] `.env` tidak dapat diakses publik.
- [ ] Document root mengarah ke folder `public/`.
- [ ] OAuth callback production terdaftar di Google Cloud Console.

## 2. Database & jobs

- [ ] Backup database sebelum migration.
- [ ] Jalankan migration dengan proses deployment yang terkendali.
- [ ] Queue worker aktif dan dimonitor.
- [ ] Scheduler berjalan.
- [ ] Failed jobs dipantau.
- [ ] Queue timeout dan retry sesuai job.

## 3. Security

- [ ] Domain allowlist benar.
- [ ] SSRF controls diuji di staging.
- [ ] Robots policy aktif.
- [ ] Crawl rate limit sesuai kapasitas website.
- [ ] OAuth token terenkripsi.
- [ ] Secret tidak tersimpan di repository.
- [ ] Rate limit login dan route sensitif.
- [ ] Authorization diuji.
- [ ] Log tidak mengandung token/secret.

## 4. GSC

- [ ] Search Console API aktif.
- [ ] OAuth consent screen selesai dikonfigurasi.
- [ ] OAuth scope read-only.
- [ ] Akun yang digunakan memiliki akses ke property.
- [ ] Property URL persis sesuai API.
- [ ] Test connection berhasil.
- [ ] Sync run tercatat.
- [ ] Data dibandingkan dengan GSC pada dimensi/periode yang sama.

## 5. Monitoring & backup

- [ ] Application logs dipantau.
- [ ] Failed jobs diperiksa.
- [ ] Database backup diuji restore.
- [ ] Disk usage dan log rotation disiapkan.
- [ ] Alert kegagalan sync/crawl dipertimbangkan.
- [ ] Retention policy disetujui perusahaan.

## 6. Go-live

- [ ] UAT oleh pengguna.
- [ ] Dokumen user guide tersedia.
- [ ] Tidak ada critical/high vulnerability yang belum ditangani.
- [ ] Ada prosedur rollback.
- [ ] Data production tidak digunakan untuk screenshot laporan tanpa izin.
