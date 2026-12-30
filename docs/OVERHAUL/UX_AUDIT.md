# UX & UI Audit — SEO TRACKER (Phase 0 & Phase 3)

## 1. Masalah Visual & Interaksi yang Ditemukan
1. **Sidebar Accordion Coupling:** Variabel `$adminConfigGroupActive` semula menyertakan route `websites.*` dan `users.*` yang berada di luar `#nbAdminSettingsSubmenu`, menyebabkan menu pengaturan terbuka sendiri saat berpindah ke halaman Websites.
2. **Kontras Tombol & Tab Aktif (< 4.5:1):** Selektor legacy `.btn-nb-primary:hover:not(:disabled)`, `.nb-tab.is-active`, `.nb-preset-tab.is-active`, `.nb-segmented-item.is-active`, dan `.nb-pagination .page-item.active .page-link` mewarisi warna teks gelap di atas warna biru primer `#2563EB`.
3. **Kepadatan Card Berlebihan:** Beberapa halaman (seperti Keyword Inventory dengan 6 kartu metrik kecil dan form kompetitor yang bertumpuk) membuat informasi utama turun ke bawah lipatan layar.
4. **Risiko Overflow URL Panjang:** URL artikel panjang di dalam flex/grid item berisiko mendorong badge keluar dari batas kartu jika `min-width: 0` dan `overflow-wrap: anywhere` tidak ditegakkan secara konsisten.

## 2. Standar Desain yang Diterapkan
- **Arah Visual:** *Clean Professional SaaS* — latar netral (`#F8FAFC`), permukaan putih (`#FFFFFF`), border tipis (`#E2E8F0`), aksen biru konsisten (`#2563EB` / hover `#1D4ED8`), tanpa glassmorphism atau dekorasi berlebihan.
- **Kepatuhan Kontras WCAG 2.2 AA:** Teks putih `#FFFFFF` di atas `#2563EB` (5.17:1) dan `#1D4ED8` (6.70:1); teks `#1D4ED8` di atas `#EFF6FF` (6.10:1); teks utama `#0F172A` di atas `#FFFFFF` (17.8:1).
- **Pencegahan Card Overflow:** Seluruh `.nb-card`, `.nb-metric-card`, `.nb-page-header`, `.saas-entity-card`, dan `.seo-pillar-card` dikunci `width: 100%; max-width: 100%; min-width: 0; box-sizing: border-box` tanpa tinggi tetap (*fixed height*) yang memotong teks.
- **Batas Ringkasan:** Overview Competitor Intelligence dibatasi maksimal 3 kartu metrik; Keyword Inventory disederhanakan menjadi 4 kartu metrik utama.
