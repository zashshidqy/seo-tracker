# 08 — SEO Rules Specification

## 1. Prinsip

SEO Checker adalah pemeriksaan heuristik berbasis HTML dan aturan internal. Hasilnya membantu review, bukan menentukan kualitas editorial secara penuh dan bukan jaminan ranking.

Setiap rule menyimpan: `check_key`, kategori, status, score possible, score awarded, message, recommendation, dan details yang aman.

Status:
- `pass`: memenuhi kondisi rule.
- `warning`: ditemukan keadaan yang perlu ditinjau.
- `fail`: kondisi pemeriksaan tidak terpenuhi.
- `not_applicable`: rule tidak berlaku/tidak dikonfigurasi.
- `error`: rule tidak berhasil dijalankan.

## 2. Bobot score

| Kategori | Bobot maksimum |
|---|---:|
| Metadata | 25 |
| Content Structure | 20 |
| Keyword Optimization | 15 |
| Image Optimization | 10 |
| Link Optimization | 10 |
| Technical SEO | 20 |
| **Total** | **100** |

### 2.1 Rincian rule awal

| Key | Rule | Bobot | Prinsip penilaian |
|---|---|---:|---|
| META_TITLE | Title tersedia, tidak kosong, panjang masuk akal | 8 | Tidak ada batas panjang absolut; rekomendasi snippet dapat berubah |
| META_DESCRIPTION | Meta description tersedia dan informatif | 7 | Panjang adalah petunjuk, bukan ranking guarantee |
| META_CANONICAL | Canonical valid dan konsisten | 5 | Periksa URL, self/cross canonical, dan redirect |
| META_OG | og:title/description/image dasar | 5 | Utamanya untuk sharing/social preview |
| CONTENT_H1 | H1 tersedia dan tidak kosong | 8 | Banyak H1 tidak otomatis penalti; struktur harus masuk akal |
| CONTENT_HEADING | Urutan H2/H3 logis | 5 | Deteksi struktur, bukan penilaian mutu tulisan |
| CONTENT_MAIN | Main content ditemukan dan tidak kosong | 7 | Word count tidak menjadi faktor tunggal |
| KEYWORD_TITLE | Focus keyword pada title jika relevan | 4 | Hanya bila focus keyword diisi |
| KEYWORD_H1 | Focus keyword pada H1 jika relevan | 4 | Hindari keyword stuffing |
| KEYWORD_DESC | Focus keyword pada description bila natural | 2 | Bukan kewajiban mutlak |
| KEYWORD_BODY | Focus keyword ditemukan di konten utama | 3 | Pemeriksaan exact/normalized phrase sederhana |
| KEYWORD_SLUG | Slug relevan dengan focus keyword | 2 | Tidak memaksa URL diubah |
| IMAGE_ALT | Alt tersedia pada gambar informatif | 7 | Gambar dekoratif boleh menggunakan alt kosong |
| IMAGE_DIMENSIONS | Width/height tersedia bila dapat diperiksa | 3 | Rekomendasi layout stability |
| LINK_INTERNAL | Ada internal links yang relevan | 5 | Tidak memakai jumlah sebagai ukuran kualitas mutlak |
| LINK_VALIDITY | URL links valid secara sintaks/host | 5 | Pemeriksaan HTTP eksternal dapat dimatikan agar tidak menjadi crawler kedua |
| TECH_HTTP | Halaman memberikan status yang sesuai | 5 | 2xx sukses; redirect dicatat terpisah |
| TECH_ROBOTS | Periksa meta robots dan X-Robots-Tag | 5 | noindex harus ditampilkan dengan konteks |
| TECH_INDEXABILITY | Canonical, robots, status tidak saling bertentangan | 5 | Interpretasi perlu review |
| TECH_SITEMAP | URL terdaftar di sitemap yang dikonfigurasi | 3 | Ketiadaan dalam sitemap bukan bukti pasti tidak terindeks |
| TECH_URL | Redirect, HTTPS, struktur URL dasar | 2 | URL pendek bukan faktor ranking tunggal |

## 3. Score dan coverage

Setiap rule yang dievaluasi mempunyai `score_possible` dan `score_awarded`.

- PASS: biasanya memperoleh bobot penuh.
- WARNING: memperoleh sebagian bobot sesuai rule.
- FAIL: memperoleh nol atau nilai rendah sesuai definisi rule.
- NOT_APPLICABLE: tidak masuk denominator score.
- ERROR: tidak masuk denominator score; coverage turun dan audit menjadi partial.

Rumus:

`coverage_pct = evaluated_weight / 100 * 100`

`seo_score = awarded_weight / evaluated_weight * 100`

Jika `evaluated_weight = 0`, score bernilai null. Tampilkan score bersama coverage. Jika coverage di bawah 80%, label score sebagai **provisional/parsial** dan jangan memberi grade seolah pemeriksaan lengkap.

Focus keyword yang tidak diisi menyebabkan kelompok keyword berstatus not_applicable. Dashboard wajib memperlihatkan coverage agar skor tanpa keyword tidak tampak setara dengan audit lengkap.

## 4. Score bands

| Score | Label |
|---|---|
| 90–100 | Excellent |
| 75–89.99 | Good |
| 60–74.99 | Needs Improvement |
| 0–59.99 | Poor |

Band ini adalah klasifikasi internal proyek, bukan klasifikasi Google.

## 5. Data extraction

- Gunakan DOM parser.
- Simpan metadata yang diperlukan saja.
- Jangan menyimpan seluruh HTML secara default.
- Tangani halaman yang memuat beberapa tag title/description/canonical.
- Pilih main content melalui heuristic yang diuji; bila tidak yakin, tandai parser confidence rendah.
- Alt kosong pada image dekoratif tidak otomatis fail.
- Internal/external ditentukan berdasarkan registrable domain atau daftar host resmi yang dikonfigurasi; jangan hanya membandingkan string sederhana.

## 6. Batasan MVP

Tidak termasuk crawling JavaScript-rendered, Lighthouse, Core Web Vitals lab/field, backlink audit, schema validation mendalam, atau simulasi hasil SERP. Fitur tersebut dapat menjadi fase berikutnya dengan sumber data dan metode yang jelas.

## 7. Versioning

Setiap audit menyimpan `scoring_version`. Perubahan bobot/rule menaikkan versi. Jangan mengubah hasil lama; lakukan audit baru untuk memperoleh skor berdasarkan versi baru.
