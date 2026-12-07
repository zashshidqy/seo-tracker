# 12 — Security, Privacy & Threat Model

## 1. Security objectives

Menjaga data login, token Google, akses website, database, dan integritas laporan. Crawler hanya boleh membaca resource yang diizinkan.

## 2. Threats and controls

| Threat | Example | Controls |
|---|---|---|
| SSRF | User memasukkan localhost/internal IP | Host allowlist, DNS/IP checks, redirect revalidation, egress control |
| DNS rebinding | Host publik resolve ke IP internal setelah validasi | Validate every resolution/hop dan pin destination bila memungkinkan |
| Redirect abuse | URL perusahaan redirect ke domain lain | Limit redirects dan validasi host tiap hop |
| XML external entity | Sitemap XML berisi external entity | Disable DTD/external entities, parser aman, size limit |
| OAuth CSRF | Callback state dipalsukan | Cryptographically random state, session binding, single use |
| Token theft | Token terlihat di frontend/log/repository | Server-side only, encrypted storage, secret manager, redact logs |
| Broken access control | Management mengakses route admin | Policies/middleware dan feature tests |
| XSS | Data HTML/title masuk UI | Blade escaping, sanitization bila render HTML diperlukan |
| SQL injection | Filter input berbahaya | Eloquent/query binding, validation |
| DoS | Crawl batch terlalu besar | Queue, rate/concurrency limit, timeout, max body/URL |
| Data leakage | Audit/debug menyimpan HTML/token | Data minimization, access restriction, retention |

## 3. URL allowlist policy

- Domain harus ditambahkan admin.
- Host match harus exact atau aturan subdomain yang eksplisit; jangan gunakan `endsWith(domain)` tanpa boundary validation.
- Hanya scheme HTTP/HTTPS.
- Resolusi DNS diperiksa untuk IPv4 dan IPv6.
- Tolak private, loopback, link-local, multicast, reserved, unspecified, dan alamat metadata cloud.
- Ulangi validasi untuk setiap redirect.
- Batasi port ke 80/443 kecuali admin menetapkan port lain secara eksplisit dan aman.
- Crawler tidak menyediakan input URL bebas yang bisa mengakses host apa pun.

## 4. Robots and respectful crawling

- Baca robots.txt sesuai kebijakan.
- Jangan bypass robots disallow, login, paywall, WAF, atau kontrol akses.
- Gunakan rate limit dan concurrency rendah secara default.
- Hindari crawl berulang tanpa kebutuhan.
- Identifikasi crawler lewat User-Agent.
- Hormati permintaan berhenti/limit dari pemilik situs.

## 5. Google OAuth security

- Gunakan scope minimal `webmasters.readonly`.
- Validasi state.
- Callback URL harus exact.
- Simpan token terenkripsi.
- Secret hanya di environment/secret manager.
- Jangan log token.
- Disconnect menghapus token lokal.
- Batasi user yang boleh melihat/mengelola koneksi.

## 6. Application security

- HTTPS di production.
- Secure, HttpOnly, SameSite cookies.
- CSRF protection.
- Rate limit login dan endpoint sensitif.
- Password hashing Laravel.
- Authorization server-side.
- Validasi dan normalisasi input.
- Output escaping.
- Backup database terenkripsi bila kebijakan perusahaan mewajibkan.
- Patch dependency berkala.

## 7. Privacy/data retention

Simpan data yang diperlukan untuk monitoring saja. Jangan menyimpan konten HTML penuh atau data personal pengunjung. GSC query dapat memuat istilah pencarian yang mungkin bersifat sensitif; akses batasi untuk staf yang berwenang dan ikuti kebijakan perusahaan. Tentukan retensi sync/log sesuai persetujuan perusahaan.

## 8. Incident response minimum

- Revoke/disconnect OAuth bila token terindikasi bocor.
- Rotate secret melalui Google Cloud Console bila diperlukan.
- Nonaktifkan crawl bila terdeteksi akses tidak semestinya.
- Simpan log kejadian tanpa secret.
- Laporkan insiden kepada penanggung jawab perusahaan.
