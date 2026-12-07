<?php

namespace Database\Seeders;

use App\Models\ApplicationSetting;
use Illuminate\Database\Seeder;

class ApplicationSettingSeeder extends Seeder
{
    /**
     * Seed non-secret baseline application settings without fabricating company domains or secrets.
     */
    public function run(): void
    {
        $defaults = [
            [
                'key' => 'allowed_hosts',
                'value' => json_encode(config('seo.allowed_hosts', []), JSON_THROW_ON_ERROR),
                'type' => 'json',
                'description' => 'Daftar domain WordPress yang diizinkan untuk di-crawl oleh sistem.',
            ],
            [
                'key' => 'sitemap_url',
                'value' => (string) config('seo.sitemap_url', ''),
                'type' => 'string',
                'description' => 'URL sitemap WordPress terverifikasi milik perusahaan.',
            ],
            [
                'key' => 'crawl_timeout',
                'value' => (string) config('seo.crawler.timeout', 15),
                'type' => 'integer',
                'description' => 'Batas waktu maksimal HTTP request crawler (detik).',
            ],
            [
                'key' => 'crawl_max_bytes',
                'value' => (string) config('seo.crawler.max_bytes', 5_242_880),
                'type' => 'integer',
                'description' => 'Batas maksimal ukuran respons HTML crawler (byte).',
            ],
            [
                'key' => 'crawl_max_redirects',
                'value' => (string) config('seo.crawler.max_redirects', 5),
                'type' => 'integer',
                'description' => 'Batas maksimal jumlah redirect hop yang diizinkan.',
            ],
            [
                'key' => 'crawl_concurrency',
                'value' => (string) config('seo.crawler.concurrency', 1),
                'type' => 'integer',
                'description' => 'Batas maksimal request paralel per host.',
            ],
            [
                'key' => 'crawl_delay_ms',
                'value' => (string) config('seo.crawler.delay_ms', 1000),
                'type' => 'integer',
                'description' => 'Jeda minimum antar request crawler (milidetik).',
            ],
        ];

        foreach ($defaults as $setting) {
            ApplicationSetting::query()->firstOrCreate(
                ['key' => $setting['key']],
                [
                    'value' => $setting['value'],
                    'type' => $setting['type'],
                    'description' => $setting['description'],
                ]
            );
        }
    }
}
