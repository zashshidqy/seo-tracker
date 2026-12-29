<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('websites', function (Blueprint $table): void {
            if (! Schema::hasColumn('websites', 'gsc_property_type')) {
                $table->string('gsc_property_type', 24)->default('url_prefix')->after('gsc_property_url');
            }
            if (! Schema::hasColumn('websites', 'google_verification_token')) {
                $table->string('google_verification_token', 255)->nullable()->after('verification_token');
            }
            if (! Schema::hasColumn('websites', 'google_verification_filename')) {
                $table->string('google_verification_filename', 255)->nullable()->after('google_verification_token');
            }
            if (! Schema::hasColumn('websites', 'verification_detected_at')) {
                $table->timestamp('verification_detected_at')->nullable()->after('verified_at');
            }
            if (! Schema::hasColumn('websites', 'gsc_auth_mode')) {
                $table->string('gsc_auth_mode', 32)->nullable()->after('gsc_property_type');
            }
            if (! Schema::hasColumn('websites', 'gsc_connection_status')) {
                $table->string('gsc_connection_status', 32)->default('disconnected')->after('gsc_auth_mode');
            }
            if (! Schema::hasColumn('websites', 'gsc_connected_at')) {
                $table->timestamp('gsc_connected_at')->nullable()->after('gsc_connection_status');
            }
            if (! Schema::hasColumn('websites', 'gsc_last_error')) {
                $table->text('gsc_last_error')->nullable()->after('gsc_connected_at');
            }
        });

        Schema::table('gsc_connections', function (Blueprint $table): void {
            if (! Schema::hasColumn('gsc_connections', 'auth_mode')) {
                $table->string('auth_mode', 32)->default('oauth')->after('property_url');
            }
        });

        Schema::table('gsc_sync_runs', function (Blueprint $table): void {
            if (! Schema::hasColumn('gsc_sync_runs', 'source')) {
                $table->string('source', 32)->default('gsc_api')->after('status');
            }
        });

        Schema::table('keyword_competitors', function (Blueprint $table): void {
            if (! Schema::hasColumn('keyword_competitors', 'competitor_name')) {
                $table->string('competitor_name', 160)->nullable()->after('competitor_domain');
            }
            if (! Schema::hasColumn('keyword_competitors', 'relevance_status')) {
                $table->string('relevance_status', 24)->default('medium')->after('competitor_name');
            }
        });

        Schema::table('keyword_inventory_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('keyword_inventory_items', 'previous_clicks')) {
                $table->unsignedInteger('previous_clicks')->nullable()->after('clicks');
            }
            if (! Schema::hasColumn('keyword_inventory_items', 'previous_impressions')) {
                $table->unsignedInteger('previous_impressions')->nullable()->after('impressions');
            }
            if (! Schema::hasColumn('keyword_inventory_items', 'previous_avg_position')) {
                $table->decimal('previous_avg_position', 6, 2)->nullable()->after('avg_position');
            }
        });
    }

    public function down(): void
    {
        Schema::table('keyword_inventory_items', function (Blueprint $table): void {
            foreach (['previous_avg_position', 'previous_impressions', 'previous_clicks'] as $col) {
                if (Schema::hasColumn('keyword_inventory_items', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('keyword_competitors', function (Blueprint $table): void {
            foreach (['relevance_status', 'competitor_name'] as $col) {
                if (Schema::hasColumn('keyword_competitors', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('gsc_sync_runs', function (Blueprint $table): void {
            if (Schema::hasColumn('gsc_sync_runs', 'source')) {
                $table->dropColumn('source');
            }
        });

        Schema::table('gsc_connections', function (Blueprint $table): void {
            if (Schema::hasColumn('gsc_connections', 'auth_mode')) {
                $table->dropColumn('auth_mode');
            }
        });

        Schema::table('websites', function (Blueprint $table): void {
            foreach ([
                'gsc_last_error',
                'gsc_connected_at',
                'gsc_connection_status',
                'gsc_auth_mode',
                'verification_detected_at',
                'google_verification_filename',
                'google_verification_token',
                'gsc_property_type',
            ] as $col) {
                if (Schema::hasColumn('websites', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
