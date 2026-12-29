<?php

namespace App\Services\Seo;

use App\Enums\CheckStatus;
use App\Enums\IssueSeverity;

class SeoIssueExplanationCatalog
{
    /**
     * Staff-friendly Indonesian explanation catalog for all 21 SEO Checker rules.
     * Technical identifiers remain available in collapsible technical detail panels.
     *
     * @return array{
     *     name: string,
     *     explanation: string,
     *     impact: string,
     *     how_to_fix: string,
     *     example: string
     * }
     */
    public function forKey(string $checkKey): array
    {
        $normalized = strtoupper(trim($checkKey));

        $catalog = [
            'META_TITLE' => [
                'name' => 'Judul Halaman (Meta Title)',
                'explanation' => 'Judul utama yang tampil sebagai tautan biru di hasil pencarian Google dan tab browser.',
                'impact' => 'Judul yang kosong, terlalu pendek, atau terlalu panjang membuat pengguna kurang tertarik mengklik halaman di Google.',
                'how_to_fix' => 'Buat judul unik sepanjang 45–60 karakter yang jelas menggambarkan isi artikel.',
                'example' => 'Panduan Memilih Sistem CCTV Kantor yang Aman dan Efisien',
            ],
            'META_DESCRIPTION' => [
                'name' => 'Deskripsi Singkat Halaman (Meta Description)',
                'explanation' => 'Ringkasan singkat isi halaman yang dapat ditampilkan Google di bawah judul hasil pencarian.',
                'impact' => 'Jika belum diisi, Google akan mengambil potongan teks acak dari halaman sehingga tampilan di hasil pencarian kurang menarik.',
                'how_to_fix' => 'Tulis ringkasan 120–160 karakter yang relevan dengan isi artikel dan mengajak pembaca berkunjung.',
                'example' => 'Pelajari cara memilih kamera CCTV kantor, estimasi titik pemasangan, dan tips keamanan jaringan perusahaan.',
            ],
            'META_CANONICAL' => [
                'name' => 'Alamat Utama Halaman (Canonical URL)',
                'explanation' => 'Penanda alamat URL utama agar Google tahu versi halaman mana yang harus diutamakan jika ada parameter URL serupa.',
                'impact' => 'Tanpa penanda yang tepat, mesin pencari bisa bingung memilih versi halaman yang ingin ditampilkan.',
                'how_to_fix' => 'Pastikan halaman memiliki tag canonical yang mengarah ke URL utama artikel sendiri (HTTPS).',
                'example' => '<link rel="canonical" href="https://domain-anda.com/artikel-utama/">',
            ],
            'META_OG' => [
                'name' => 'Pratinjau Media Sosial (Open Graph)',
                'explanation' => 'Informasi judul, deskripsi, dan gambar pratinjau ketika tautan artikel dibagikan ke WhatsApp, LinkedIn, atau media sosial.',
                'impact' => 'Tautan yang dibagikan terlihat kurang rapi atau tanpa gambar pratinjau sehingga rasio klik lebih rendah.',
                'how_to_fix' => 'Lengkapi tag og:title, og:description, dan og:image pada halaman atau pengaturan SEO website.',
                'example' => 'Pastikan artikel memiliki gambar utama (Featured Image) dan deskripsi pratinjau media sosial.',
            ],
            'CONTENT_H1' => [
                'name' => 'Judul Utama Artikel (Heading H1)',
                'explanation' => 'Judul utama di bagian atas isi artikel yang membantu pembaca dan Google mengenali topik inti halaman.',
                'impact' => 'Halaman tanpa H1 atau dengan lebih dari satu H1 membuat struktur topik halaman kurang jelas.',
                'how_to_fix' => 'Pastikan setiap halaman hanya memiliki tepat satu judul utama (H1) yang sesuai dengan topik artikel.',
                'example' => 'Gunakan H1 hanya untuk judul artikel, lalu gunakan H2 dan H3 untuk subjudul di bawahnya.',
            ],
            'CONTENT_HEADING_HIERARCHY' => [
                'name' => 'Urutan Subjudul Artikel (Hierarki Heading)',
                'explanation' => 'Susunan subjudul artikel yang rapi dari H1 ke H2, lalu H3, tanpa melompat langsung misalnya dari H2 ke H4.',
                'impact' => 'Susunan subjudul yang meloncat membuat pembaca sulit memindai isi artikel dan struktur dokumen kurang teratur.',
                'how_to_fix' => 'Rapikan level heading secara berurutan (H1 → H2 → H3) pada editor artikel.',
                'example' => 'Judul Artikel (H1) → Bagian Utama (H2) → Poin Rincian (H3).',
            ],
            'CONTENT_MAIN' => [
                'name' => 'Kelengkapan Isi Konten Utama',
                'explanation' => 'Memeriksa apakah artikel memiliki panjang dan kedalaman informasi yang memadai untuk menjawab kebutuhan pembaca.',
                'impact' => 'Artikel yang terlalu singkat sering dianggap kurang informatif dibanding artikel pesaing.',
                'how_to_fix' => 'Tambahkan penjelasan yang bermanfaat, langkah praktis, atau jawaban pertanyaan umum pembaca (umumnya minimal 300–600 kata).',
                'example' => 'Sertakan latar belakang masalah, langkah solusi, serta ringkasan rekomendasi di akhir artikel.',
            ],
            'KEYWORD_TITLE' => [
                'name' => 'Kata Kunci Utama di Judul Halaman',
                'explanation' => 'Memeriksa apakah kata kunci target artikel sudah muncul pada judul halaman.',
                'impact' => 'Pembaca dan mesin pencari lebih mudah mengenali relevansi halaman jika kata kunci utama tampak di judul.',
                'how_to_fix' => 'Sisipkan kata kunci utama secara natural di judul halaman, idealnya dekat bagian awal.',
                'example' => 'Jika kata kunci "jasa pasang cctv", contoh judul: "Jasa Pasang CCTV Profesional untuk Gudang & Kantor".',
            ],
            'KEYWORD_H1' => [
                'name' => 'Kata Kunci Utama di Judul Artikel (H1)',
                'explanation' => 'Memeriksa keberadaan kata kunci target pada judul utama (H1) yang dibaca pengunjung pertama kali.',
                'impact' => 'Judul artikel yang tidak selaras dengan kata kunci target mengurangi kejelasan topik utama.',
                'how_to_fix' => 'Masukkan kata kunci target secara wajar ke dalam judul H1 artikel.',
                'example' => 'Samakan topik inti antara judul halaman (Meta Title) dan judul H1 artikel.',
            ],
            'KEYWORD_DESC' => [
                'name' => 'Kata Kunci Utama di Deskripsi Halaman',
                'explanation' => 'Memeriksa apakah kata kunci target tercantum dalam Meta Description halaman.',
                'impact' => 'Google sering menebalkan kata yang cocok dengan pencarian pengguna di deskripsi sehingga lebih menarik perhatian.',
                'how_to_fix' => 'Masukkan kata kunci target satu kali secara alami di dalam kalimat Meta Description.',
                'example' => 'Temukan layanan jasa pasang cctv bergaransi resmi dengan teknisi berpengalaman untuk perusahaan Anda.',
            ],
            'KEYWORD_BODY' => [
                'name' => 'Penggunaan Kata Kunci di Isi Artikel',
                'explanation' => 'Memeriksa apakah kata kunci target dibahas secara wajar di paragraf isi, subjudul, dan deskripsi gambar.',
                'impact' => 'Jika kata kunci hampir tidak muncul di isi artikel, halaman sulit dinilai relevan dengan topik tersebut.',
                'how_to_fix' => 'Gunakan kata kunci target secara natural di paragraf pembuka, beberapa bagian isi, dan subjudul yang relevan tanpa berlebihan.',
                'example' => 'Sebutkan kata kunci utama pada 100 kata pertama dan jelaskan manfaatnya secara alami di isi artikel.',
            ],
            'KEYWORD_SLUG' => [
                'name' => 'Kata Kunci Utama di Alamat URL (Slug)',
                'explanation' => 'Memeriksa apakah alamat URL artikel sudah singkat dan mengandung kata kunci utama.',
                'impact' => 'URL yang bersih dan sesuai topik lebih mudah diingat pembaca dan langsung memberi konteks halaman.',
                'how_to_fix' => 'Gunakan URL singkat berbahasa jelas dengan tanda hubung (-) yang memuat kata kunci utama. Hati-hati mengubah URL artikel lama agar tidak memutus tautan tanpa redirect.',
                'example' => 'https://domain-anda.com/jasa-pasang-cctv-kantor/',
            ],
            'IMAGE_ALT' => [
                'name' => 'Teks Alternatif Gambar (Alt Text)',
                'explanation' => 'Deskripsi singkat pada setiap gambar agar dapat dibaca oleh mesin pencari maupun pembaca layar (aksesibilitas).',
                'impact' => 'Gambar tanpa alt text tidak terbaca konteksnya oleh Google Images dan mengurangi aksesibilitas halaman.',
                'how_to_fix' => 'Isi kolom Alt Text pada gambar informatif di editor dengan deskripsi singkat mengenai isi gambar.',
                'example' => 'Teknisi memasang kamera CCTV di area pintu masuk gudang.',
            ],
            'IMAGE_DIMENSIONS' => [
                'name' => 'Ukuran Dimensi Gambar (Width & Height)',
                'explanation' => 'Penanda lebar dan tinggi gambar agar tata letak halaman tidak bergeser mendadak saat gambar dimuat.',
                'impact' => 'Gambar tanpa dimensi dapat membuat tampilan halaman melompat-lompat saat dibuka di ponsel (CLS).',
                'how_to_fix' => 'Pastikan gambar yang disisipkan menyertakan atribut width dan height sesuai rasio aslinya.',
                'example' => 'Gunakan fitur sisip gambar bawaan CMS agar ukuran lebar dan tinggi terisi otomatis.',
            ],
            'LINK_INTERNAL' => [
                'name' => 'Tautan ke Halaman Lain di Website Sendiri (Internal Link)',
                'explanation' => 'Tautan di dalam artikel yang mengarah ke halaman atau artikel relevan lainnya di website yang sama.',
                'impact' => 'Tanpa internal link, pengunjung lebih cepat meninggalkan website dan Google lebih sulit menemukan halaman penting lainnya.',
                'how_to_fix' => 'Tambahkan 2–4 tautan relevan menuju artikel terkait atau halaman layanan perusahaan.',
                'example' => 'Arahkan frasa "layanan instalasi jaringan" ke halaman layanan resmi perusahaan.',
            ],
            'LINK_VALIDITY' => [
                'name' => 'Kualitas & Format Tautan pada Halaman',
                'explanation' => 'Memeriksa apakah tautan di dalam halaman memiliki alamat yang valid dan tidak rusak secara format.',
                'impact' => 'Tautan yang rusak atau kosong mengganggu pengalaman membaca dan menurunkan kepercayaan pengunjung.',
                'how_to_fix' => 'Periksa kembali tautan yang kosong atau salah ketik dan perbaiki alamat tujuannya.',
                'example' => 'Pastikan seluruh tautan dimulai dengan https:// yang valid, bukan # kosong atau alamat salah ketik.',
            ],
            'TECH_HTTP' => [
                'name' => 'Status Akses Halaman (HTTP Status)',
                'explanation' => 'Memeriksa apakah halaman dapat dibuka dengan normal oleh browser dan mesin pencari (kode 200 OK).',
                'impact' => 'Halaman yang error (404/500) atau terlalu banyak pengalihan tidak akan tampil baik di hasil pencarian.',
                'how_to_fix' => 'Pastikan halaman dapat diakses langsung tanpa error server dan tanpa rantai redirect berlebihan.',
                'example' => 'Buka URL di tab samaran browser dan pastikan halaman langsung tampil utuh.',
            ],
            'TECH_ROBOTS' => [
                'name' => 'Izin Akses Crawler (Robots.txt)',
                'explanation' => 'Memeriksa apakah file robots.txt website mengizinkan mesin pencari membaca halaman ini.',
                'impact' => 'Jika diblokir oleh robots.txt, Google tidak dapat merayapi isi halaman.',
                'how_to_fix' => 'Periksa pengaturan robots.txt bersama tim teknis dan pastikan URL artikel publik tidak diblokir.',
                'example' => 'Pastikan tidak ada aturan Disallow yang secara tidak sengaja memblokir folder artikel.',
            ],
            'TECH_INDEXABILITY' => [
                'name' => 'Izin Tampil di Google (Indexability)',
                'explanation' => 'Memeriksa apakah halaman diizinkan masuk ke indeks Google (tidak memiliki tanda noindex).',
                'impact' => 'Jika halaman bertanda noindex, halaman sama sekali tidak akan muncul di hasil pencarian Google.',
                'how_to_fix' => 'Hapus pengaturan noindex pada halaman artikel publik agar Google dapat menampilkannya.',
                'example' => 'Pada pengaturan SEO halaman, pastikan opsi "Izinkan mesin pencari menampilkan halaman ini" aktif.',
            ],
            'TECH_SITEMAP' => [
                'name' => 'Keterdaftaran di Peta Situs (Sitemap)',
                'explanation' => 'Memeriksa apakah halaman sudah masuk dalam daftar peta situs (XML Sitemap) website.',
                'impact' => 'Halaman yang tidak ada di sitemap bisa lebih lambat ditemukan oleh mesin pencari.',
                'how_to_fix' => 'Pastikan artikel berstatus publik (Published) dan generator sitemap website aktif.',
                'example' => 'Verifikasi URL artikel muncul di sitemap website Anda.',
            ],
            'TECH_URL' => [
                'name' => 'Kebersihan Struktur URL',
                'explanation' => 'Memeriksa apakah URL menggunakan HTTPS yang aman, mudah dibaca, dan tidak terlalu panjang atau penuh simbol acak.',
                'impact' => 'URL yang rapi dan aman meningkatkan kepercayaan pengunjung saat melihat tautan.',
                'how_to_fix' => 'Gunakan HTTPS serta struktur URL singkat huruf kecil yang dipisahkan tanda hubung (-).',
                'example' => 'https://domain-anda.com/tips-keamanan-jaringan-kantor/',
            ],
        ];

        return $catalog[$normalized] ?? [
            'name' => str_replace('_', ' ', ucwords(strtolower($normalized), '_')),
            'explanation' => 'Pemeriksaan kualitas SEO halaman berdasarkan aturan internal SEO TRACKER.',
            'impact' => 'Perbaikan pada aspek ini membantu meningkatkan keterbacaan halaman bagi pengunjung dan mesin pencari.',
            'how_to_fix' => 'Ikuti rekomendasi teknis yang tertera pada detail pemeriksaan.',
            'example' => 'Periksa halaman secara langsung setelah melakukan pembaruan lalu jalankan audit ulang.',
        ];
    }

    public function priorityLabel(?IssueSeverity $severity, ?CheckStatus $checkStatus = null): string
    {
        if ($checkStatus === CheckStatus::Pass) {
            return 'Sudah Baik (Passed)';
        }

        if (in_array($checkStatus, [CheckStatus::NotApplicable, CheckStatus::Error], true)) {
            return 'Tidak dapat diperiksa';
        }

        return match ($severity) {
            IssueSeverity::Critical => 'Sangat Mendesak (Critical)',
            IssueSeverity::High => 'Prioritas Tinggi (High)',
            IssueSeverity::Medium => 'Perlu Diperbaiki (Medium)',
            IssueSeverity::Low => 'Saran Penyempurnaan (Low)',
            default => $checkStatus === CheckStatus::Fail ? 'Prioritas Tinggi' : 'Perlu Diperbaiki',
        };
    }

    public function friendlyCheckStatusLabel(?CheckStatus $status): string
    {
        return match ($status) {
            CheckStatus::Pass => 'Passed (Baik)',
            CheckStatus::Warning => 'Perlu Diperbaiki',
            CheckStatus::Fail => 'Bermasalah',
            CheckStatus::NotApplicable, CheckStatus::Error => 'Tidak dapat diperiksa',
            default => 'Tidak dapat diperiksa',
        };
    }

    /**
     * @return list<array{key: string, label: string, variant: string, meaning: string}>
     */
    public function severityGuide(): array
    {
        return [
            [
                'key' => 'critical',
                'label' => 'Critical',
                'variant' => 'fail',
                'meaning' => 'Menghambat halaman tampil di Google atau gagal diakses (misal halaman error / noindex). Tangani segera.',
            ],
            [
                'key' => 'high',
                'label' => 'High',
                'variant' => 'fail',
                'meaning' => 'Berdampak besar pada tampilan hasil pencarian atau kejelasan topik utama (misal judul/H1 bermasalah).',
            ],
            [
                'key' => 'medium',
                'label' => 'Medium',
                'variant' => 'warning',
                'meaning' => 'Perlu diperbaiki untuk meningkatkan kualitas konten, klik pencarian, atau struktur halaman.',
            ],
            [
                'key' => 'low',
                'label' => 'Low',
                'variant' => 'info',
                'meaning' => 'Saran penyempurnaan tambahan yang baik diterapkan jika waktu tersedia.',
            ],
            [
                'key' => 'passed',
                'label' => 'Passed',
                'variant' => 'pass',
                'meaning' => 'Parameter sudah memenuhi standar pemeriksaan SEO internal.',
            ],
        ];
    }
}
