# KNOWN ISSUES & RESIDUAL RISKS — SEO TRACKER

*Diperbarui: 31 Desember 2026*

| ID | Kategori | Temuan Aktual | Dampak | Status / Mitigasi |
|---|---|---|---|---|
| **ISS-01** | Dependencies / Security | `composer audit` melaporkan 47 security advisories pada 13 package PHP di `composer.lock` (termasuk `laravel/framework < 13.46.0`, `guzzlehttp/guzzle`, `egulias/email-validator`, `symfony/routing`). | Sedang–Tinggi pada produksi jika tidak di-patch. | Terdokumentasi; rencanakan `composer update` patch-only di jendela maintenance diikuti full test suite (tidak dilakukan upgrade otomatis tanpa persetujuan). |
| **ISS-02** | Billing / Payment | `PaymentGatewayInterface` masih menggunakan `NullPaymentGateway` (manual invoice verification aktif; pembayaran otomatis belum terhubung ke Midtrans/Xendit/Stripe). | Belum dapat self-checkout otomatis saat Commercial Mode dibuka. | Status transparan *Payment Integration Not Configured*; nol transaksi palsu. |
| **ISS-03** | Phone Verification | Normalisasi E.164 dan pencatatan nomor telepon sudah aktif, namun SMS/WhatsApp OTP gateway belum dikonfigurasi. | Verifikasi identitas saat ini bertumpu pada Email OTP + anti-abuse risk scoring. | Dinyatakan jujur tanpa tampilan OTP SMS palsu; siap disambungkan via provider di Master Admin. |
| **ISS-04** | Infrastructure / Queue | Lingkungan Windows Laragon lokal menjalankan MySQL secara manual; produksi shared hosting menggunakan cron untuk scheduler/queue. | Risiko delay job pada beban multi-tenant tinggi. | Rekomendasikan migrasi ke VPS + Redis + Supervisor ketika tenant aktif berkembang. |
| **ISS-05** | Security Testing | Pengujian keamanan otomatis (PHPUnit) belum menggantikan penetration testing manual & external DAST. | Risiko logic edge case pada lingkungan produksi nyata. | Dicatat pada `SECURITY_ASSESSMENT.md` sebagai kebutuhan human security review sebelum go-live komersial penuh. |
