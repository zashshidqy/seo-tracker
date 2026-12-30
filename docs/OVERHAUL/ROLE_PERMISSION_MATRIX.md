# Role & Permission Matrix — SEO TRACKER

| Capability | Platform Master Admin (`is_master_admin`) | Company Owner / Company Admin | Management | SEO Staff | Viewer |
|---|:---:|:---:|:---:|:---:|:---:|
| Akses `/master-admin/*` (Companies, Plans, Add-ons, Billing, Disputes) | Ya | Tidak (`403`) | Tidak (`403`) | Tidak (`403`) | Tidak (`403`) |
| Konfigurasi Global (Google OAuth Client, Email SMTP, Free Discovery / SERP, Audit TTL & Queue) | Ya | Tidak (`403`) | Tidak (`403`) | Tidak (`403`) | Tidak (`403`) |
| Controlled Support Session ke Workspace Pelanggan (`READ-ONLY` default, tercatat di audit log) | Ya | Tidak (`403`) | Tidak (`403`) | Tidak (`403`) | Tidak (`403`) |
| Mengelola Anggota Tim, Role, Pengaturan & Pengajuan Verifikasi Perusahaan (`/company/*`) | Via Support Mode | Ya (workspace sendiri) | Tidak (`403`) | Tidak (`403`) | Tidak (`403`) |
| Menambah, Memverifikasi & Menghubungkan Website ke GSC (`/websites/*`) | Ya | Ya (workspace sendiri) | Lihat saja | Lihat saja | Lihat saja |
| Membaca Dashboard, SEO Analysis, Pages, Issues, Keyword Inventory, Competitors, Search Performance | Ya | Ya (workspace sendiri) | Ya (workspace sendiri) | Ya (workspace sendiri) | Ya (workspace sendiri) |
| Automatic On-Demand Audit saat membuka halaman detail artikel | Ya | Ya | Ya | Ya | Ya |
| Mutasi Operasional SEO (Tambah/Edit Artikel, Update Issue, Catat Improvement, Discover/Crawl/Exclude Kompetitor) | Ya | Ya (bila role operasional Admin/Staff) | Tidak | Ya | Tidak |
| Melihat & Mengekspor Laporan PDF / Excel / Markdown | Ya | Ya | Ya | Sesuai Gate `export-reports` | Lihat saja |
