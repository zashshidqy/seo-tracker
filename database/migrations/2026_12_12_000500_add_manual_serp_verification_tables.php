<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('serp_rank_snapshots', function (Blueprint $table) {
            if (! Schema::hasColumn('serp_rank_snapshots', 'recorded_by')) {
                $table->foreignId('recorded_by')
                    ->nullable()
                    ->after('sync_history_id')
                    ->constrained('users')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('serp_rank_snapshots', 'source_type')) {
                $table->string('source_type', 32)
                    ->default('manual_observation')
                    ->after('provider')
                    ->index();
            }

            if (! Schema::hasColumn('serp_rank_snapshots', 'notes')) {
                $table->text('notes')
                    ->nullable()
                    ->after('error_message');
            }
        });

        if (! Schema::hasTable('manual_serp_result_urls')) {
            Schema::create('manual_serp_result_urls', function (Blueprint $table) {
                $table->id();
                $table->foreignId('snapshot_id')
                    ->constrained('serp_rank_snapshots')
                    ->cascadeOnDelete();
                $table->foreignId('managed_keyword_id')
                    ->constrained('managed_keywords')
                    ->cascadeOnDelete();
                $table->foreignId('article_id')
                    ->nullable()
                    ->constrained('articles')
                    ->nullOnDelete();
                $table->unsignedSmallInteger('position');
                $table->string('url', 2048);
                $table->string('normalized_url', 2048);
                $table->string('title', 512)->nullable();
                $table->boolean('is_best')->default(false);
                $table->boolean('is_target')->default(false);
                $table->timestamps();

                $table->index(['snapshot_id', 'position'], 'idx_manual_serp_urls_snap_pos');
                $table->index(['managed_keyword_id', 'article_id'], 'idx_manual_serp_urls_kw_article');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_serp_result_urls');

        Schema::table('serp_rank_snapshots', function (Blueprint $table) {
            if (Schema::hasColumn('serp_rank_snapshots', 'recorded_by')) {
                $table->dropConstrainedForeignId('recorded_by');
            }
            if (Schema::hasColumn('serp_rank_snapshots', 'source_type')) {
                $table->dropColumn('source_type');
            }
            if (Schema::hasColumn('serp_rank_snapshots', 'notes')) {
                $table->dropColumn('notes');
            }
        });
    }
};
