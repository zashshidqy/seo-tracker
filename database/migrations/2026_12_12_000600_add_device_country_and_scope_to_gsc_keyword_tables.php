<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('keyword_sync_histories', function (Blueprint $table) {
            $table->string('sync_scope', 32)->default('all')->after('search_type')->index();
            $table->string('device', 20)->default('all')->after('sync_scope')->index();
            $table->string('country_code', 10)->default('all')->after('device')->index();
        });

        Schema::table('keyword_daily_metrics', function (Blueprint $table) {
            $table->string('device', 20)->default('all')->after('search_type')->index();
            $table->string('country_code', 10)->default('all')->after('device')->index();
            $table->unique(
                ['connection_id', 'property_hash', 'search_type', 'device', 'country_code', 'query_hash', 'data_date'],
                'kw_daily_logical_v3_unique'
            );
            $table->dropUnique('kw_daily_logical_v2_unique');
        });

        Schema::table('keyword_page_metrics', function (Blueprint $table) {
            $table->string('device', 20)->default('all')->after('search_type')->index();
            $table->string('country_code', 10)->default('all')->after('device')->index();
            $table->unique(
                ['connection_id', 'property_hash', 'search_type', 'device', 'country_code', 'query_hash', 'page_url_hash', 'data_date'],
                'kw_page_logical_v3_unique'
            );
            $table->dropUnique('kw_page_logical_v2_unique');
        });
    }

    public function down(): void
    {
        Schema::table('keyword_page_metrics', function (Blueprint $table) {
            $table->unique(
                ['connection_id', 'property_hash', 'search_type', 'query_hash', 'page_url_hash', 'data_date'],
                'kw_page_logical_v2_unique'
            );
            $table->dropUnique('kw_page_logical_v3_unique');
            $table->dropIndex(['country_code']);
            $table->dropIndex(['device']);
            $table->dropColumn(['device', 'country_code']);
        });

        Schema::table('keyword_daily_metrics', function (Blueprint $table) {
            $table->unique(
                ['connection_id', 'property_hash', 'search_type', 'query_hash', 'data_date'],
                'kw_daily_logical_v2_unique'
            );
            $table->dropUnique('kw_daily_logical_v3_unique');
            $table->dropIndex(['country_code']);
            $table->dropIndex(['device']);
            $table->dropColumn(['device', 'country_code']);
        });

        Schema::table('keyword_sync_histories', function (Blueprint $table) {
            $table->dropIndex(['country_code']);
            $table->dropIndex(['device']);
            $table->dropIndex(['sync_scope']);
            $table->dropColumn(['sync_scope', 'device', 'country_code']);
        });
    }
};
