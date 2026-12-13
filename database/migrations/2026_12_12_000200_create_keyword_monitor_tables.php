<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('keyword_sync_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->constrained('gsc_connections')->cascadeOnDelete();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('property_url', 2048);
            $table->string('sync_type', 20)->default('manual')->index(); // manual | automatic
            $table->string('status', 20)->default('queued')->index(); // queued | running | completed | failed
            $table->date('start_date');
            $table->date('end_date');
            $table->date('latest_data_date')->nullable();
            $table->unsignedInteger('rows_received')->default(0);
            $table->unsignedInteger('keywords_processed')->default(0);
            $table->unsignedInteger('pages_processed')->default(0);
            $table->string('error_code', 80)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['connection_id', 'status', 'created_at'], 'kw_sync_conn_status_idx');
        });

        Schema::create('keyword_daily_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->constrained('gsc_connections')->cascadeOnDelete();
            $table->foreignId('sync_history_id')->nullable()->constrained('keyword_sync_histories')->nullOnDelete();
            $table->char('property_hash', 64);
            $table->string('query', 500);
            $table->char('query_hash', 64);
            $table->date('data_date');
            $table->unsignedBigInteger('clicks')->default(0);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->decimal('ctr', 12, 10)->default(0);
            $table->decimal('avg_position', 12, 4)->nullable();
            $table->timestamps();

            $table->unique(
                ['connection_id', 'property_hash', 'query_hash', 'data_date'],
                'kw_daily_logical_unique'
            );
            $table->index(['connection_id', 'property_hash', 'data_date'], 'kw_daily_filter_idx');
            $table->index(['query_hash', 'data_date'], 'kw_daily_query_date_idx');
        });

        Schema::create('keyword_page_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->constrained('gsc_connections')->cascadeOnDelete();
            $table->foreignId('sync_history_id')->nullable()->constrained('keyword_sync_histories')->nullOnDelete();
            $table->char('property_hash', 64);
            $table->string('query', 500);
            $table->char('query_hash', 64);
            $table->string('page_url', 2048);
            $table->char('page_url_hash', 64);
            $table->foreignId('article_id')->nullable()->constrained('articles')->nullOnDelete();
            $table->string('page_title', 500)->nullable();
            $table->date('data_date');
            $table->unsignedBigInteger('clicks')->default(0);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->decimal('ctr', 12, 10)->default(0);
            $table->decimal('avg_position', 12, 4)->nullable();
            $table->timestamps();

            $table->unique(
                ['connection_id', 'property_hash', 'query_hash', 'page_url_hash', 'data_date'],
                'kw_page_logical_unique'
            );
            $table->index(['connection_id', 'property_hash', 'data_date'], 'kw_page_filter_idx');
            $table->index(['query_hash', 'data_date'], 'kw_page_query_date_idx');
            $table->index(['page_url_hash'], 'kw_page_url_hash_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('keyword_page_metrics');
        Schema::dropIfExists('keyword_daily_metrics');
        Schema::dropIfExists('keyword_sync_histories');
    }
};
