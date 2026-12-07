<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed local development demo accounts only when SEO_LOCAL_DEMO_PASSWORD is explicitly configured.
     * Never create demo accounts in production or with a hardcoded default password.
     */
    public function run(): void
    {
        $this->call(ApplicationSettingSeeder::class);

        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('Demo seeder dilewati di luar environment local/testing. Gunakan `php artisan app:create-user` untuk membuat akun.');

            return;
        }

        $localDemoPassword = trim((string) config('seo.local_demo_password', ''));

        if ($localDemoPassword === '') {
            $this->command?->warn('SEO_LOCAL_DEMO_PASSWORD kosong. Akun demo tidak dibuat. Isi SEO_LOCAL_DEMO_PASSWORD di .env lokal atau gunakan `php artisan app:create-user`.');

            return;
        }

        $demoUsers = [
            [
                'name' => 'Admin Demo',
                'email' => 'admin@demo.local',
                'role' => UserRole::Admin,
                'is_active' => true,
            ],
            [
                'name' => 'SEO Staff Demo',
                'email' => 'staff@demo.local',
                'role' => UserRole::SeoStaff,
                'is_active' => true,
            ],
            [
                'name' => 'Management Demo',
                'email' => 'management@demo.local',
                'role' => UserRole::Management,
                'is_active' => true,
            ],
        ];

        foreach ($demoUsers as $attributes) {
            User::query()->updateOrCreate(
                ['email' => $attributes['email']],
                [
                    'name' => $attributes['name'],
                    'role' => $attributes['role'],
                    'is_active' => $attributes['is_active'],
                    'password' => $localDemoPassword,
                    'email_verified_at' => now(),
                ]
            );
        }
    }
}
