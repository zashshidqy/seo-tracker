# Contributing Guide — SEO TRACKER

Panduan ini menetapkan standar Git, kualitas kode, pengujian, dan keamanan untuk pengembangan **SEO TRACKER**.

---

## 1. Branching Strategy

Branch utama yang stabil adalah **`main`**. Jangan mengembangkan fitur langsung di `main` setelah repository aktif; gunakan branch sesuai jenis pekerjaan:

- **Fitur baru (`feat/`):**
  - `feat/authentication`
  - `feat/article-management`
  - `feat/seo-audit`
  - `feat/seo-issues`
  - `feat/gsc-integration`
  - `feat/gsc-dashboard`
  - `feat/reporting`
- **Perbaikan bug (`fix/`):**
  - `fix/database-connection`
  - `fix/seo-crawler`
  - `fix/gsc-sync`
- **Dokumentasi (`docs/`):**
  - `docs/project-documentation`
  - `docs/api-documentation`
- **Maintenance / konfigurasi (`chore/`):**
  - `chore/git-standards`
  - `chore/dependency-upgrade`

### Aturan Branch
- `main` harus selalu dalam kondisi stabil (tests & build lulus).
- **Dilarang melakukan force push** (`git push --force`) ke `main` atau branch bersama.
- Jangan menghapus branch yang belum di-merge tanpa persetujuan maintainer.

---

## 2. Conventional Commits

Setiap commit wajib mengikuti format **Conventional Commits**:

```text
type(scope): description
```

### Tipe Commit yang Diizinkan
| Type | Penggunaan |
|---|---|
| `feat` | Penambahan fitur baru |
| `fix` | Perbaikan bug |
| `docs` | Perubahan dokumentasi |
| `style` | Perubahan formatting/CSS tanpa mengubah logika bisnis |
| `refactor` | Perubahan struktur kode tanpa menambah fitur atau mengubah perilaku |
| `test` | Penambahan atau perbaikan unit/feature/security test |
| `chore` | Konfigurasi, tooling, maintenance repository |
| `perf` | Peningkatan performa |
| `build` | Perubahan build system atau dependency (`composer.json`, `package.json`, `vite.config.js`) |
| `ci` | Perubahan pipeline CI/CD |

### Contoh Commit yang Benar
- `chore(git): configure repository standards and ignore rules`
- `feat(auth): implement session authentication and role middleware`
- `feat(articles): implement article management and URL normalization`
- `feat(seo-audit): implement metadata checker`
- `feat(gsc): integrate Google OAuth read-only flow`
- `fix(database): resolve MySQL index length limit on normalized_url`
- `docs(readme): improve installation and queue instructions`
- `test(auth): add inactive user and rate limiting tests`

### Aturan Commit
1. **Satu commit = satu tujuan logis.** Jangan mencampur perubahan fitur, dokumentasi, dan bugfix yang tidak berkaitan dalam satu commit.
2. **Dilarang** menggunakan pesan commit generik seperti `update`, `fix`, `final`, `changes`, `update again`, atau `testing`.
3. Gunakan scope yang konsisten (`git`, `config`, `auth`, `ui`, `articles`, `sitemap`, `crawler`, `seo-audit`, `seo-issues`, `gsc`, `reports`, `database`, `docs`, `readme`).
4. **Jangan gunakan `git add .` secara membabi buta.** Stage file secara selektif berdasarkan kelompok perubahan, dan periksa `git status` serta `git diff --cached` sebelum commit.
5. Jangan commit kode yang belum diverifikasi (`php artisan test`, Pint, dan `npm run build` jika menyentuh aset).

---

## 3. Pull Request Rules

1. Buat Pull Request dari branch `feat/*`, `fix/*`, atau `docs/*` menuju `main`.
2. Sertakan ringkasan perubahan, alasan, dampak database/migration, dan bukti hasil test aktual pada deskripsi PR.
3. Pastikan tidak ada file sensitif (`.env`, token, log, dump SQL) dalam diff PR.
4. Pastikan seluruh automated test dan pemeriksaan gaya kode lulus sebelum merge.
5. Perbarui `PROJECT_STATUS.md` dan `CHANGELOG.md` ketika modul/fase selesai.

---

## 4. Code Quality Rules

- Ikuti arsitektur **Laravel Modular Monolith**:
  - **Controller harus tipis** (hanya orkestrasi request/response).
  - Gunakan **Form Requests** untuk seluruh validasi input.
  - Gunakan **Policies / Middleware** untuk otorisasi di sisi server (jangan hanya menyembunyikan tombol di UI).
  - Letakkan business logic di **Services / Actions** (`app/Services/`).
  - Gunakan **Queued Jobs** untuk crawling, sitemap import besar, dan sinkronisasi GSC.
  - Gunakan **Enums / constants** untuk nilai status dan role.
- Pastikan kode lulus format **Laravel Pint** (`php vendor/bin/pint --test`).
- Hindari menambahkan framework frontend baru (React, Vue, Inertia, Livewire) atau dependency besar tanpa persetujuan.

---

## 5. Testing Requirements

Sebelum commit atau mengajukan Pull Request, jalankan:

```powershell
php artisan test
php vendor/bin/pint --test
npm run build
```

- Setiap fitur baru wajib memiliki Unit Test dan/atau Feature Test yang relevan.
- Fitur crawler, sitemap parser, OAuth, dan export wajib disertai Security Test (SSRF, redirect abuse, XXE, OAuth state, authorization, formula injection).
- Test otomatis harus menggunakan fixture/mock dan tidak bergantung pada website produksi atau kredensial Google nyata.
- Jangan mengklaim test lulus apabila belum benar-benar dijalankan.

---

## 6. Security Requirements

- **Dilarang keras** memasukkan `.env`, password, OAuth client secret, access/refresh token, API key, private key, atau dump database ke dalam Git atau log.
- Gunakan placeholder pada `.env.example` dan simpan kredensial nyata hanya di `.env` lokal / secret manager server.
- Jangan pernah menampilkan token OAuth di Blade, JavaScript, atau respons JSON.
- Crawler hanya boleh mengakses host yang ada di domain allowlist admin, menolak IP internal/privat/metadata (IPv4 & IPv6), memvalidasi setiap redirect hop, dan menghormati `robots.txt`.
- Jika suatu secret tidak sengaja terlanjur masuk ke commit, **hentikan push segera**, laporkan ke maintainer, dan lakukan rotasi kredensial terkait.
