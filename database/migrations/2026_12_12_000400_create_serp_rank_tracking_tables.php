<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('managed_keywords', function (Blueprint $table) {
            $table->id();
            $table->string('keyword', 255);
            $table->char('keyword_hash', 64)->index();
            // Unique active key (hash|country|language) cleared on soft delete so history is preserved
            $table->string('active_uniqueness_key', 100)->nullable()->unique('uq_managed_keywords_active_scope');
            $table->string('target_url', 2048)->nullable();
            $table->char('target_url_hash', 64)->nullable()->index();
            $table->foreignId('article_id')->nullable()->constrained('articles')->nullOnDelete();
            $table->char('country_code', 2)->default('ID');
            $table->string('location_name', 120)->default('Indonesia (Nationwide)');
            $table->string('language_code', 10)->default('id');
            $table->unsignedSmallInteger('search_depth')->default(30);
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['country_code', 'language_code', 'is_active'], 'idx_managed_kw_scope_active');
        });

        Schema::create('keyword_tracking_configurations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('managed_keyword_id')->constrained('managed_keywords')->cascadeOnDelete();
            $table->string('search_engine', 30)->default('google');
            $table->char('country_code', 2)->default('ID');
            $table->string('location_name', 120)->default('Indonesia (Nationwide)');
            $table->unsignedInteger('location_code')->nullable();
            $table->string('language_code', 10)->default('id');
            $table->string('device', 16); // desktop | mobile
            $table->unsignedSmallInteger('search_depth')->default(30);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_status', 32)->nullable();
            $table->unsignedSmallInteger('last_domain_rank')->nullable();
            $table->unsignedSmallInteger('last_target_url_rank')->nullable();
            $table->timestamps();

            $table->unique(
                ['managed_keyword_id', 'search_engine', 'country_code', 'language_code', 'device'],
                'uq_kw_tracking_config_device'
            );
            $table->index(['device', 'is_active'], 'idx_kw_tracking_device_active');
        });

        Schema::create('serp_sync_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('managed_keyword_id')->nullable()->constrained('managed_keywords')->nullOnDelete();
            $table->string('device_scope', 16)->default('both'); // desktop | mobile | both
            $table->string('provider', 40);
            $table->string('sync_type', 20)->default('manual'); // manual | automatic
            $table->string('status', 20)->default('queued'); // queued | running | completed | partial | failed
            $table->unsignedInteger('total_checks')->default(0);
            $table->unsignedInteger('completed_checks')->default(0);
            $table->unsignedInteger('failed_checks')->default(0);
            $table->unsignedInteger('api_requests_count')->default(0);
            $table->decimal('estimated_cost_usd', 10, 6)->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->text('error_message')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'idx_serp_sync_status_created');
            $table->index(['managed_keyword_id', 'device_scope', 'status'], 'idx_serp_sync_scope_status');
        });

        Schema::create('serp_rank_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('managed_keyword_id')->constrained('managed_keywords')->cascadeOnDelete();
            $table->foreignId('tracking_configuration_id')->constrained('keyword_tracking_configurations')->cascadeOnDelete();
            $table->foreignId('sync_history_id')->nullable()->constrained('serp_sync_histories')->nullOnDelete();
            $table->char('snapshot_key', 64)->unique('uq_serp_snapshot_idempotency');
            $table->string('provider', 40);
            $table->string('provider_request_id', 128)->nullable();
            $table->char('country_code', 2)->default('ID');
            $table->string('location_name', 120)->default('Indonesia (Nationwide)');
            $table->unsignedInteger('location_code')->nullable();
            $table->string('language_code', 10)->default('id');
            $table->string('device', 16); // desktop | mobile
            $table->unsignedSmallInteger('search_depth')->default(30);
            $table->timestamp('checked_at');
            $table->string('status', 32); // found | not_found_within_limit | failed | provider_unconfigured
            $table->unsignedSmallInteger('domain_rank')->nullable();
            $table->foreignId('best_article_id')->nullable()->constrained('articles')->nullOnDelete();
            $table->string('best_url', 2048)->nullable();
            $table->string('best_title', 512)->nullable();
            $table->string('target_url', 2048)->nullable();
            $table->unsignedSmallInteger('target_url_rank')->nullable();
            $table->boolean('target_url_found')->default(false);
            $table->json('matched_urls')->nullable();
            $table->unsignedSmallInteger('total_organic_results_checked')->default(0);
            $table->decimal('cost_usd', 10, 6)->nullable();
            $table->string('error_code', 64)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['tracking_configuration_id', 'checked_at'], 'idx_serp_snap_config_time');
            $table->index(['managed_keyword_id', 'device', 'checked_at'], 'idx_serp_snap_kw_device_time');
            $table->index(['status', 'checked_at'], 'idx_serp_snap_status_time');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serp_rank_snapshots');
        Schema::dropIfExists('serp_sync_histories');
        Schema::dropIfExists('keyword_tracking_configurations');
        Schema::dropIfExists('managed_keywords');
    }
};
