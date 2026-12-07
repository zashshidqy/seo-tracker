<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class CreateUserCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:create-user
        {--name= : Nama lengkap pengguna}
        {--email= : Alamat email login}
        {--role=admin : Role pengguna (admin, seo_staff, management)}
        {--password= : Password akun (jika kosong akan diminta secara interaktif)}
        {--inactive : Buat akun dalam keadaan nonaktif}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Membuat akun pengguna internal SEO TRACKER secara aman tanpa registrasi publik';

    public function handle(): int
    {
        $name = (string) ($this->option('name') ?: $this->ask('Nama lengkap'));
        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Email login'))));
        $role = (string) ($this->option('role') ?: $this->choice('Pilih role', UserRole::values(), 0));
        $password = (string) ($this->option('password') ?: $this->secret('Password (minimal 8 karakter)'));
        $isActive = ! (bool) $this->option('inactive');

        $validator = Validator::make(
            [
                'name' => $name,
                'email' => $email,
                'role' => $role,
                'password' => $password,
            ],
            [
                'name' => ['required', 'string', 'max:150'],
                'email' => ['required', 'email', 'max:190', 'unique:users,email'],
                'role' => ['required', Rule::in(UserRole::values())],
                'password' => ['required', 'string', Password::min(8)],
            ]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'role' => $role,
            'password' => $password,
            'is_active' => $isActive,
            'email_verified_at' => now(),
        ]);

        $this->info("Pengguna berhasil dibuat: {$user->email} (role: {$user->role->value}, active: ".($user->is_active ? 'yes' : 'no').').');

        return self::SUCCESS;
    }
}
