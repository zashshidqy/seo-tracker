# 11 — UI/UX Guideline: Neobrutalism

## 1. Tujuan desain

Membangun interface internal yang tegas, mudah dipindai, konsisten, dan tidak terlihat seperti template dashboard generik. Neobrutalism digunakan secara terkontrol agar data tetap mudah dibaca.

## 2. Visual identity

- Background utama: off-white `#F7F7F2` atau `#FAFAF5`.
- Surface: putih `#FFFFFF`.
- Border: hitam `#171717`, 2px.
- Primary accent: yellow `#FACC15`.
- Secondary accent: lime `#A3E635`.
- Supporting accent: light blue `#93C5FD`.
- Text: near-black `#171717`.
- Muted text: gray yang memenuhi kontras aksesibilitas.
- Shadow: hard offset 4–5px, hitam dengan opacity tinggi.
- Radius: kecil dan konsisten, umumnya 4–8px.
- Font: Plus Jakarta Sans atau Space Grotesk; gunakan satu keluarga utama.

## 3. Komponen

### Sidebar
- Lebar konsisten.
- Logo + nama aplikasi.
- Group menu Monitoring dan Management.
- Active state dengan blok accent dan border.
- Collapse untuk tablet/mobile.

### Topbar
- Breadcrumb.
- Page title.
- Status Google connection.
- User menu.

### Metric card
- Label singkat.
- Angka besar.
- Comparison period bila data mendukung.
- Sumber data dan tanggal data.

### Buttons
- Border 2px.
- Hard shadow.
- Hover tidak mengubah layout secara berlebihan.
- Active/pressed: shadow berkurang dan elemen bergeser kecil.
- Disabled/loading state jelas.

### Tables
- Header kuat dan kontras.
- Row height cukup.
- Pagination.
- Search/filter berada dekat tabel.
- Jangan menjadikan semua cell berwarna.

### Status labels
- PASS: hijau.
- WARNING: kuning/oranye.
- FAIL: merah.
- INFO/NOT_APPLICABLE: netral/biru.
- Selalu sertakan teks/icon, jangan hanya warna.

### Forms
- Label di atas input.
- Helper text menjelaskan format.
- Error dekat field.
- Submit/loading feedback.
- Konfirmasi untuk archive/disconnect.

## 4. Layout per halaman

- Dashboard: metric cards, trend chart, issue summary, top/bottom pages.
- Articles: table, filters, add/import buttons, audit status.
- SEO audit detail: score + coverage, category breakdown, check list, issue list.
- GSC performance: date filter, report type, metric cards, daily chart, dimension tabs/tables.
- Issues: severity/status filters, description, recommendation, action history.
- Reports: filter periode, article, report type, export.
- Settings: connection, domain allowlist, sitemap, scheduler.

## 5. Responsive

- Desktop: sidebar tetap dan konten multi-column.
- Tablet: sidebar collapse, metric grid 2 kolom.
- Mobile: sidebar drawer, metric cards 1 kolom, table horizontal scroll/card mode, filter dalam panel collapse.
- Tidak boleh ada tombol aksi utama yang tertutup.

## 6. Accessibility

- Kontras teks minimal sesuai WCAG AA sejauh memungkinkan.
- Focus ring keyboard visible.
- Input memiliki label.
- Gunakan semantic HTML.
- Chart memiliki summary atau data table alternatif.
- Status tidak disampaikan lewat warna saja.
- Hindari animasi berlebihan; hormati reduced motion.

## 7. UI states wajib

Setiap halaman yang mengambil data harus memiliki loading, empty, error, partial, success, dan unauthorized state sesuai kebutuhan.

## 8. Hindari

- Glassmorphism.
- Gradient dekoratif berlebihan.
- Banyak warna aksen sekaligus.
- Shadow blur lembut yang tidak sesuai Neobrutalism.
- Card terlalu rapat.
- Grafik tanpa label/periode/sumber data.
- Fake metrics di production.

Mockup/dummy data hanya boleh digunakan dalam seeder atau environment demo, dan harus jelas bukan data perusahaan.
