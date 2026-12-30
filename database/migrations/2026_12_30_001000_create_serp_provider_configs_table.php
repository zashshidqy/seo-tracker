<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Additive: multi-provider SERP configuration (adapter based, credentials encrypted).
 * Legacy single-provider settings in application_settings are COPIED (never deleted).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('serp_provider_configs')) {
            Schema::create('serp_provider_configs', function (Blueprint $table): void {
                $table->id();
                $table->string('identifier', 60)->unique();
                $table->string('adapter', 60);
                $table->string('name', 120);
                $table->boolean('is_enabled')->default(false);
                $table->boolean('is_default')->default(false);
                $table->boolean('is_fallback')->default(false);
                $table->longText('credentials')->nullable();
                $table->unsignedInteger('monthly_limit')->default(0);
                $table->unsignedInteger('daily_limit')->default(0);
                $table->unsignedTinyInteger('results_limit')->default(20);
                $table->decimal('cost_per_request_usd', 8, 4)->default(0);
                $table->string('default_country', 5)->default('ID');
                $table->string('default_language', 5)->default('id');
                $table->string('default_device', 10)->default('desktop');
                $table->string('usage_month', 7)->nullable();
                $table->unsignedInteger('used_month')->default(0);
                $table->date('usage_date')->nullable();
                $table->unsignedInteger('used_today')->default(0);
                $table->unsignedInteger('failed_count')->default(0);
                $table->string('connection_status', 40)->default('not_configured');
                $table->timestamp('last_tested_at')->nullable();
                $table->string('last_test_message', 255)->nullable();
                $table->timestamps();
            });
        }

        $this->importLegacySettings();
    }

    public function down(): void
    {
        Schema::dropIfExists('serp_provider_configs');
    }

    private function importLegacySettings(): void
    {
        try {
            if (! Schema::hasTable('application_settings') || DB::table('serp_provider_configs')->exists()) {
                return;
            }

            $get = static fn (string $key, mixed $default = null): mixed => DB::table('application_settings')->where('key', $key)->value('value') ?? $default;

            $driver = strtolower(trim((string) $get('serp_provider_driver', 'none')));
            if ($driver === '' || $driver === 'none') {
                return;
            }

            $apiKey = '';
            $enc = (string) $get('serp_provider_api_key_enc', '');
            if ($enc !== '') {
                try {
                    $apiKey = trim((string) Crypt::decryptString($enc));
                } catch (Throwable) {
                    $apiKey = '';
                }
            }

            DB::table('serp_provider_configs')->insert([
                'identifier' => $driver,
                'adapter' => $driver,
                'name' => ucfirst($driver),
                'is_enabled' => filter_var($get('serp_provider_enabled', false), FILTER_VALIDATE_BOOLEAN),
                'is_default' => true,
                'credentials' => $apiKey !== '' ? Crypt::encryptString(json_encode(['api_key' => $apiKey])) : null,
                'monthly_limit' => max(0, (int) $get('serp_provider_monthly_limit', 500)),
                'results_limit' => max(10, min(30, (int) $get('serp_provider_results_limit', 20))),
                'cost_per_request_usd' => max(0, (float) $get('serp_provider_cost_per_request_usd', 0.001)),
                'connection_status' => $apiKey !== '' ? 'not_tested' : 'missing_credentials',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (Throwable) {
            // Legacy import is best effort; never block the migration.
        }
    }
};
