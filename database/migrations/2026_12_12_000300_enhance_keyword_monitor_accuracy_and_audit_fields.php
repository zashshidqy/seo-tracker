<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('keyword_sync_histories', function (Blueprint $table) {
            $table->string('search_type', 30)->default('web')->after('property_url');
            $table->json('dimensions_used')->nullable()->after('search_type');
            $table->unsignedInteger('requests_count')->default(0)->after('rows_received');
            $table->unsignedInteger('rows_saved')->default(0)->after('requests_count');
            $table->unsignedInteger('rows_updated')->default(0)->after('rows_saved');
            $table->unsignedInteger('duplicates_prevented')->default(0)->after('rows_updated');
            $table->boolean('fetch_completed')->default(true)->after('duplicates_prevented');
            $table->unsignedInteger('duration_ms')->nullable()->after('fetch_completed');
            $table->json('audit_metadata')->nullable()->after('error_message');
        });

        Schema::table('keyword_daily_metrics', function (Blueprint $table) {
            $table->string('search_type', 30)->default('web')->after('property_hash')->index();
            $table->unique(
                ['connection_id', 'property_hash', 'search_type', 'query_hash', 'data_date'],
                'kw_daily_logical_v2_unique'
            );
            $table->dropUnique('kw_daily_logical_unique');
        });

        Schema::table('keyword_page_metrics', function (Blueprint $table) {
            $table->string('search_type', 30)->default('web')->after('property_hash')->index();
            $table->unique(
                ['connection_id', 'property_hash', 'search_type', 'query_hash', 'page_url_hash', 'data_date'],
                'kw_page_logical_v2_unique'
            );
            $table->dropUnique('kw_page_logical_unique');
        });
    }

    public function down(): void
    {
        Schema::table('keyword_page_metrics', function (Blueprint $table) {
            $table->unique(
                ['connection_id', 'property_hash', 'query_hash', 'page_url_hash', 'data_date'],
                'kw_page_logical_unique'
            );
            $table->dropUnique('kw_page_logical_v2_unique');
            $table->dropIndex(['search_type']);
            $table->dropColumn('search_type');
        });

        Schema::table('keyword_daily_metrics', function (Blueprint $table) {
            $table->unique(
                ['connection_id', 'property_hash', 'query_hash', 'data_date'],
                'kw_daily_logical_unique'
            );
            $table->dropUnique('kw_daily_logical_v2_unique');
            $table->dropIndex(['search_type']);
            $table->dropColumn('search_type');
        });

        Schema::table('keyword_sync_histories', function (Blueprint $table) {
            $table->dropColumn([
                'search_type',
                'dimensions_used',
                'requests_count',
                'rows_saved',
                'rows_updated',
                'duplicates_prevented',
                'fetch_completed',
                'duration_ms',
                'audit_metadata',
            ]);
        });
    }
};
