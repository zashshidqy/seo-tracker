<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gsc_connections', function (Blueprint $table) {
            if (! Schema::hasColumn('gsc_connections', 'company_id')) {
                $table->foreignId('company_id')->nullable()->after('id')->constrained('companies')->nullOnDelete();
                $table->index(['company_id', 'disconnected_at'], 'gsc_connections_company_active_idx');
            }
            if (! Schema::hasColumn('gsc_connections', 'google_email')) {
                $table->string('google_email', 190)->nullable()->after('google_subject');
            }
            if (! Schema::hasColumn('gsc_connections', 'google_name')) {
                $table->string('google_name', 160)->nullable()->after('google_email');
            }
            if (! Schema::hasColumn('gsc_connections', 'connection_status')) {
                $table->string('connection_status', 40)->default('connected')->after('auth_mode');
            }
            if (! Schema::hasColumn('gsc_connections', 'last_tested_at')) {
                $table->timestamp('last_tested_at')->nullable()->after('connected_at');
            }
            if (! Schema::hasColumn('gsc_connections', 'last_synced_at')) {
                $table->timestamp('last_synced_at')->nullable()->after('last_tested_at');
            }
            if (! Schema::hasColumn('gsc_connections', 'last_error_code')) {
                $table->string('last_error_code', 64)->nullable()->after('disconnected_at');
            }
            if (! Schema::hasColumn('gsc_connections', 'last_error_message')) {
                $table->text('last_error_message')->nullable()->after('last_error_code');
            }
        });

        Schema::table('websites', function (Blueprint $table) {
            if (! Schema::hasColumn('websites', 'gsc_connection_id')) {
                $table->foreignId('gsc_connection_id')->nullable()->after('gsc_property_url')->constrained('gsc_connections')->nullOnDelete();
            }
            if (! Schema::hasColumn('websites', 'gsc_permission_level')) {
                $table->string('gsc_permission_level', 60)->nullable()->after('gsc_property_type');
            }
            if (! Schema::hasColumn('websites', 'gsc_last_synced_at')) {
                $table->timestamp('gsc_last_synced_at')->nullable()->after('gsc_connected_at');
            }
        });

        // Non-destructive backfill of company_id for existing gsc_connections
        $connections = DB::table('gsc_connections')->whereNull('company_id')->get(['id', 'website_id', 'user_id', 'disconnected_at']);
        foreach ($connections as $conn) {
            $companyId = null;
            if ($conn->website_id) {
                $companyId = DB::table('websites')->where('id', $conn->website_id)->value('company_id');
            }
            if (! $companyId && $conn->user_id) {
                $companyId = DB::table('users')->where('id', $conn->user_id)->value('active_company_id');
            }
            if ($companyId) {
                DB::table('gsc_connections')->where('id', $conn->id)->update([
                    'company_id' => $companyId,
                    'connection_status' => $conn->disconnected_at ? 'not_connected' : 'connected',
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('websites', function (Blueprint $table) {
            if (Schema::hasColumn('websites', 'gsc_connection_id')) {
                $table->dropConstrainedForeignId('gsc_connection_id');
            }
            if (Schema::hasColumn('websites', 'gsc_permission_level')) {
                $table->dropColumn('gsc_permission_level');
            }
            if (Schema::hasColumn('websites', 'gsc_last_synced_at')) {
                $table->dropColumn('gsc_last_synced_at');
            }
        });

        Schema::table('gsc_connections', function (Blueprint $table) {
            if (Schema::hasColumn('gsc_connections', 'company_id')) {
                $table->dropIndex('gsc_connections_company_active_idx');
                $table->dropConstrainedForeignId('company_id');
            }
            foreach (['google_email', 'google_name', 'connection_status', 'last_tested_at', 'last_synced_at', 'last_error_code', 'last_error_message'] as $col) {
                if (Schema::hasColumn('gsc_connections', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
