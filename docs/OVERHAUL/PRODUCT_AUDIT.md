# Product Audit — SEO TRACKER (Phase 0)

## 1. Kondisi Awal Sebelum Overhaul
SEO TRACKER awalnya dibangun sebagai dashboard monitoring SEO internal untuk satu situs WordPress (dengan ketergantungan kuat pada plugin Yoast SEO), lalu berkembang secara bertahap menjadi aplikasi multi-company SaaS. Akibat pertumbuhan bertahap tersebut, ditemukan enam friksi produk utama:

1. **Fragmentasi Navigasi:** Banyak menu terpisah untuk alur yang sama (`Article Management`, `SEO Checker`, `Audit History`, `SEO Issues`, `GSC Performance`, `Keyword Monitor`, `Article Performance`, `Ranking Monitor`).
2. **Bug Accordion Sidebar:** Mengklik link tingkat atas (seperti `Websites` atau `User Management`) ikut membuka grup `System & Settings` karena pencampuran antara *active route state* dan *expanded group state*.
3. **Kontras UI Aktif Tidak Terbaca:** Perubahan token warna utama ke `#2563EB` bertabrakan dengan aturan CSS legacy yang memasang teks gelap (`#0F172A`) di atas latar biru gelap pada kondisi `:hover` dan `.is-active`.
4. **Alur Audit Artikel Manual:** Pengguna harus membuka daftar artikel, berpindah halaman, dan menekan tombol *Start Audit* berulang kali tanpa mekanisme berbagi hasil (*shared results*) yang tahan terhadap klik paralel banyak staf.
5. **Analisis Kompetitor Terbatas & Manual:** Kompetitor semula hanya berupa catatan domain per keyword tanpa *feature parity* audit publik dan mengharuskan input manual.
6. **Ketergantungan Eksternal:** Beberapa fitur awal mengasumsikan ketersediaan Yoast Focus Keyphrase atau API SERP berbayar.

## 2. Keputusan Rekonstruksi Produk
- **6 Grup Navigasi Berbasis Tujuan** di Company Workspace (`Dashboard`, `Websites`, `SEO Analysis`, `Search Intelligence`, `Reports`, `Team & Settings`), terpisah total dari **Master Admin Console**.
- **Native Universal SEO Engine (`native-seo-v2.0`)**: 21 aturan evaluasi HTML + 5 pilar kesehatan tanpa wajib Yoast/Rank Math.
- **Automatic On-Demand Article Audit**: klik artikel → hasil valid langsung tampil (< TTL 24 jam) atau otomatis dijadwalkan di background dengan atomic lock & `ShouldBeUnique` (5 staf membuka artikel sama = 1 job bersama).
- **Unified Competitor Feature Parity & Free Autonomous Discovery**: satu mesin analisis untuk *Own Website* dan *Competitor Website*, dilengkapi tombol `Discover Competitors` berbasis sumber gratis (`SearXNG` self-hosted + `DuckDuckGo Instant` + observasi tersimpan) tanpa paid SERP API dan tanpa Google scraping.
