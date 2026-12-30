# New User Flows — SEO TRACKER

## 1. End-to-End Primary User Journey
1. **Register & Verify Email OTP:** Pendaftaran publik membuat akun + kode OTP 6 digit; setelah terverifikasi, workspace dibuat dengan status perusahaan `unverified` (tanpa mengunci nama PT secara eksklusif sebelum verifikasi legal).
2. **Unified 4-Step Website & Google Setup (`/websites/create` & `/websites/{id}`):**
   - Langkah 1: Website Information (nama, domain, platform).
   - Langkah 2: Website Verification (Meta Tag, HTML File, DNS TXT, GA/GTM).
   - Langkah 3: One-Click Google OAuth & pemilihan properti Search Console (opsional — crawler & audit teknis tetap dapat langsung dipakai tanpa GSC).
   - Langkah 4: Crawl Configuration & Finish Setup.
3. **Automatic On-Demand Article Audit (`/articles/{id}`):**
   - Pengguna cukup membuka menu `SEO Analysis → Pages & Content` lalu mengklik halaman mana pun.
   - Jika audit valid (< TTL 24 jam, versi sama, konten tidak berubah), hasil langsung tampil.
   - Jika belum pernah diaudit atau sudah kedaluwarsa, tepat 1 job background dijadwalkan untuk seluruh pengguna workspace sambil tetap menampilkan hasil sebelumnya (jika ada).
4. **Before & After SEO Improvement (`/articles/{id}`):**
   - Tinjau 4 bucket temuan (`Critical`, `Needs Improvement`, `Optimization Opportunities`, `Passed`) → terapkan perbaikan di website → catat tindakan di `SEO Improvement Tracking` → klik `Validate Fix` untuk membandingkan skor dan status check sebelum vs sesudah.
5. **Autonomous Competitor Discovery (`/competitors`):**
   - Buka `Search Intelligence → Competitor Intelligence` → klik **`Discover Competitors`**.
   - Sistem otomatis mengekstrak topik/keyword, mencari kandidat domain lewat sumber gratis, membuat profil kompetitor, melakukan crawl halaman publiknya, memantau perubahan HTML mingguan, dan menyediakan perbandingan `Compare My Website` + ekspor `.md`.
