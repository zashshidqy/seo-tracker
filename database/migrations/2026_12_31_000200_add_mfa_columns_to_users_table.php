<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'mfa_secret_encrypted')) {
                $table->text('mfa_secret_encrypted')->nullable()->after('platform_role');
            }
            if (! Schema::hasColumn('users', 'mfa_enabled_at')) {
                $table->timestamp('mfa_enabled_at')->nullable()->after('mfa_secret_encrypted');
            }
            if (! Schema::hasColumn('users', 'mfa_recovery_codes')) {
                $table->text('mfa_recovery_codes')->nullable()->after('mfa_enabled_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $drops = array_values(array_filter(
                ['mfa_secret_encrypted', 'mfa_enabled_at', 'mfa_recovery_codes'],
                static fn (string $col): bool => Schema::hasColumn('users', $col)
            ));
            if ($drops !== []) {
                $table->dropColumn($drops);
            }
        });
    }
};
