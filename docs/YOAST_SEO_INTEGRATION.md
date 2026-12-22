# Integrasi Yoast SEO Focus Keyphrase — SEO TRACKER

Dokumen ini menjelaskan cara kerja, konfigurasi WordPress, mapping database, aturan prioritas, mekanisme fallback manual, serta cara menguji integrasi **Yoast SEO Focus Keyphrase** dengan **SEO TRACKER**.

> **Prinsip Keamanan:**
> - SEO TRACKER **tidak pernah** mengakses database WordPress secara langsung.
> - Metadata privat Yoast (`_yoast_wpseo_focuskw`) **tidak boleh** dibuka secara publik agar kompetitor tidak dapat membaca target keyword internal perusahaan.
> - Jangan pernah menyimpan `WP_REST_APP_PASSWORD` atau kredensial lain di Git, log, maupun dokumentasi.

---

## 1. Hasil Investigasi WordPress REST API & Yoast SEO

Berdasarkan pemeriksaan langsung pada WordPress REST API website perusahaan:
- Endpoint `/wp-json/wp/v2/posts`, `/wp-json/wp/v2/pages`, dan `/wp-json/yoast/v1/get_head` menyediakan **`yoast_head_json`**.
- Namun **`yoast_head_json` hanya berisi metadata SEO publik** (`title`, `description`, `robots`, `canonical`, `og_*`, `twitter_*`, dan `schema`).
- Field **`schema.keywords`** yang tampil di JSON-LD publik adalah daftar **WordPress Tags**, **bukan** Focus Keyphrase yang ditentukan editor di Yoast SEO.
- Secara default, Yoast SEO menyimpan Focus Keyphrase pada post meta privat **`_yoast_wpseo_focuskw`** dan **tidak mengeksposnya** ke REST API publik.

Oleh karena itu, diperlukan pendaftaran **custom REST field read-only yang dilindungi autentikasi** di sisi WordPress.

---

## 2. Konfigurasi WordPress yang Diperlukan (Untuk Administrator WordPress)

Administrator WordPress perlu melakukan 2 langkah aman berikut (tidak mengubah konten artikel maupun perilaku SEO publik):

### Langkah A — Daftarkan Custom REST Field Read-Only (`yoast_focuskw`)

Tambahkan snippet berikut melalui plugin **Code Snippets**, **MU-Plugin** (`wp-content/mu-plugins/seo-tracker-yoast-field.php`), atau `functions.php` child theme:

```php
<?php
/**
 * Expose Yoast SEO Focus Keyphrase read-only via WordPress REST API
 * strictly for authenticated editors (never exposed to public visitors).
 */
add_action('rest_api_init', function (): void {
    foreach (['post', 'page'] as $postType) {
        register_rest_field($postType, 'yoast_focuskw', [
            'get_callback' => static function (array $object): ?string {
                // Hanya pengguna terautentikasi dengan izin edit_posts yang dapat membaca Focus Keyphrase.
                if (! current_user_can('edit_posts')) {
                    return null;
                }

                $value = get_post_meta((int) ($object['id'] ?? 0), '_yoast_wpseo_focuskw', true);

                return is_string($value) ? trim($value) : '';
            },
            'update_callback' => null, // Read-only
            'schema' => [
                'description' => 'Yoast SEO Focus Keyphrase (authenticated read-only)',
                'type' => ['string', 'null'],
                'context' => ['view', 'edit'],
                'readonly' => true,
            ],
        ]);
    }
});
```

**Keamanan snippet di atas:**
- Request publik tanpa autentikasi selalu menerima `"yoast_focuskw": null` (kompetitor tidak dapat mengintip focus keyphrase).
- Hanya membaca satu field meta (`_yoast_wpseo_focuskw`) dan bersifat **read-only** (`update_callback => null`).
- Kompatibel dengan WordPress REST API (`posts` dan `pages`) serta seluruh versi modern Yoast SEO.

### Langkah B — Buat WordPress Application Password

1. Login ke **WordPress Admin** menggunakan akun internal (role minimal `Editor` atau akun service khusus read-only yang memiliki capability `edit_posts`).
2. Buka **Users → Profile → Application Passwords**.
3. Isi nama aplikasi: `SEO Tracker Read-Only`, lalu klik **Add New Application Password**.
4. Salin password yang dihasilkan dan pasang di file `.env` server **SEO TRACKER** (jangan pernah di-commit ke Git):

```dotenv
WP_REST_USERNAME="username-wordpress-anda"
WP_REST_APP_PASSWORD="xxxx xxxx xxxx xxxx xxxx xxxx"
WP_YOAST_FOCUS_FIELD=yoast_focuskw
```

---

## 3. Endpoint & Field yang Didukung SEO TRACKER

Class `App\Services\WordPress\YoastFocusKeyphraseResolver` membaca endpoint WordPress REST API pada domain allowlist (dengan proteksi SSRF `DestinationValidator` & `SafeHttpFetcher`):

- `GET /wp-json/wp/v2/posts?per_page=100&page=1&context=edit&_fields=link,slug,meta,yoast_meta,yoast_head_json,yoast_focuskw` (dengan `context=edit`, Basic Auth, dan header `Cache-Control: no-cache` saat `WP_REST_USERNAME` & `WP_REST_APP_PASSWORD` tersedia agar melewati cache REST publik yang berpotensi menyimpan nilai `null`).
- `GET /wp-json/wp/v2/pages?per_page=100&page=1&context=edit&_fields=link,slug,meta,yoast_meta,yoast_head_json,yoast_focuskw` (tanpa autentikasi, parameter `context=edit` dan header `Cache-Control: no-cache` tidak dikirim).

Urutan ekstraksi field Focus Keyphrase yang didukung (hanya dari sumber Yoast autentik, tidak pernah dari tags atau GSC):
1. Custom REST field sesuai `WP_YOAST_FOCUS_FIELD` (default: `yoast_focuskw`).
2. Post meta terdaftar: `meta._yoast_wpseo_focuskw`.
3. Extension Yoast eksplisit (jika tersedia): `yoast_meta.focuskw` atau `yoast_head_json.focuskw`.

Resolver membedakan secara tegas 3 status:
- `found`: Focus Keyphrase Yoast tersedia dan tidak kosong.
- `empty`: Field REST tersedia/terautentikasi, tetapi editor WordPress belum mengisi Focus Keyphrase pada artikel tersebut.
- `unavailable`: REST API tidak terjangkau, autentikasi belum diatur (`yoast_focuskw: null`), atau custom REST field belum dipasang di WordPress.

---

## 4. Mapping Database & Prioritas Sumber Data

Migration `2026_12_12_000100_add_focus_keyword_metadata_to_articles_table.php` menambahkan metadata berikut ke tabel `articles` secara aman (tanpa menghapus data lama):

| Kolom `articles` | Tipe | Fungsi |
|---|---|---|
| `focus_keyword` | `varchar(255)` nullable | **Focus Keyword efektif** yang dibaca oleh SEO Checker, Reports, dan AI SEO Assistant. |
| `focus_keyword_source` | `varchar(20)` indexed | Sumber aktif: `yoast`, `manual`, atau `none`. |
| `yoast_focus_keyword` | `varchar(255)` nullable | Nilai Focus Keyphrase terakhir yang tersinkron dari Yoast SEO. |
| `manual_focus_keyword` | `varchar(255)` nullable | Nilai fallback manual yang dimasukkan editor di SEO TRACKER. |
| `focus_keyword_synced_at` | `timestamp` nullable | Waktu terakhir sinkronisasi Yoast SEO berhasil diverifikasi. |

### Aturan Prioritas & Penanganan Konflik

Diterapkan terpusat di `App\Services\Articles\FocusKeywordSyncService`:

1. **Prioritas 1 (`yoast`):** Jika Focus Keyphrase Yoast tersedia (`status = found`), nilainya menjadi `focus_keyword` aktif (`focus_keyword_source = yoast`).
2. **Prioritas 2 (`manual`):** Jika Yoast kosong atau belum tersedia, `manual_focus_keyword` digunakan sebagai fallback (`focus_keyword_source = manual`).
3. **Prioritas 3 (`none`):** Jika keduanya kosong, `focus_keyword = null` (`focus_keyword_source = none`).
4. **Proteksi Fallback Manual:** Import/sync ulang dengan metadata Yoast kosong atau tidak tersedia **tidak pernah menghapus** keyword manual yang sudah ada.
5. **Penanganan Konflik Eksplisit:** Jika sebuah artikel memiliki Yoast Focus Keyphrase **sekaligus** fallback manual yang berbeda, keduanya tetap disimpan terpisah; Yoast aktif sebagai sumber utama, UI menampilkan notifikasi konflik secara transparan, dan jika suatu saat keyphrase Yoast dihapus, sistem otomatis kembali menggunakan fallback manual.
6. **Tidak Mengambil GSC Query Otomatis:** Search query Google Search Console tidak pernah ditetapkan secara otomatis sebagai `focus_keyword`.

---

## 5. Integrasi SEO Checker

- Pencocokan frasa di `AbstractKeywordRule` dan `KeywordSlugRule` menggunakan **exact Unicode word-boundary matching** untuk mencegah *false positive* substring (misal keyword `"seo"` tidak akan cocok dengan kata `"paseo"`).
- Elemen yang dievaluasi dengan Focus Keyword (tanpa mengubah bobot 21 rule / 100 poin):
  - **SEO Title** (`KEYWORD_TITLE`)
  - **Meta Description** (`KEYWORD_DESC`)
  - **URL Slug** (`KEYWORD_SLUG`)
  - **H1** (`KEYWORD_H1`)
  - **Body Content, Subheading (H2/H3), & Image Alt** (`KEYWORD_BODY` mengevaluasi konten utama sekaligus memeriksa pencocokan frasa pada subheading H2/H3 dan alt text gambar informatif pada `details` & rekomendasi).
- Jika `focus_keyword` kosong (`none`), seluruh 5 rule keyword otomatis berstatus **Not Applicable** (0 poin possible) dan halaman detail audit menampilkan peringatan **Focus Keyword Belum Ditentukan** beserta panduan pengisian lewat Yoast SEO atau manual.

---

## 6. Cara Sinkronisasi & Menguji Integrasi

### A. Verifikasi Endpoint WordPress (Setelah Snippet Dipasang)

1. **Uji tanpa login (harus bernilai `null`, bukan bocor ke publik):**
   ```bash
   curl -s "https://domain-anda.com/wp-json/wp/v2/posts?per_page=1&_fields=link,yoast_focuskw"
   ```
2. **Uji dengan WordPress Application Password (harus menampilkan Focus Keyphrase):**
   ```bash
   curl -s -u "USERNAME_WP:APP_PASSWORD_WP" \
     "https://domain-anda.com/wp-json/wp/v2/posts?per_page=1&_fields=link,yoast_focuskw"
   ```

### B. Sinkronisasi di SEO TRACKER

- **Saat Import Sitemap:** otomatis menarik Focus Keyphrase Yoast untuk artikel baru maupun memperbarui artikel lama tanpa membuat duplikasi.
- **Melalui UI Daftar Artikel (`/articles`):** klik tombol **Sync Yoast Keyword**.
- **Melalui UI Detail Artikel (`/articles/{id}`):** klik **Sinkronkan dari Yoast SEO**, atau ubah fallback manual pada card **Ubah Focus Keyword Manual**.
- **Melalui Artisan CLI:**
  ```bash
  php artisan app:sync-yoast-keywords --limit=100
  ```

### C. Menjalankan Pengujian Otomatis

```bash
php artisan test --filter=YoastFocusKeyphraseIntegrationTest
php artisan test
php vendor/bin/pint --test
npm run build
```
