<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('websites', 'crawl_settings')) {
            Schema::table('websites', function (Blueprint $table) {
                $table->json('crawl_settings')->nullable()->after('sitemap_url');
            });
        }

        Schema::table('keyword_inventory_items', function (Blueprint $table) {
            if (! Schema::hasColumn('keyword_inventory_items', 'search_intent')) {
                $table->string('search_intent', 40)->nullable()->after('category');
            }
            if (! Schema::hasColumn('keyword_inventory_items', 'best_own_position')) {
                $table->unsignedSmallInteger('best_own_position')->nullable()->after('avg_position');
            }
            if (! Schema::hasColumn('keyword_inventory_items', 'own_pages_count')) {
                $table->unsignedSmallInteger('own_pages_count')->default(0)->after('best_own_position');
            }
            if (! Schema::hasColumn('keyword_inventory_items', 'competitors_count')) {
                $table->unsignedSmallInteger('competitors_count')->default(0)->after('own_pages_count');
            }
            if (! Schema::hasColumn('keyword_inventory_items', 'last_serp_checked_at')) {
                $table->timestamp('last_serp_checked_at')->nullable()->after('last_synced_at');
            }
        });

        if (! Schema::hasTable('keyword_page_appearances')) {
            Schema::create('keyword_page_appearances', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->foreignId('keyword_inventory_item_id')->constrained('keyword_inventory_items')->cascadeOnDelete();
                $table->foreignId('article_id')->nullable()->constrained('articles')->nullOnDelete();
                $table->string('url', 2048);
                $table->char('normalized_url_hash', 64);
                $table->string('page_title', 500)->nullable();
                $table->string('page_type', 40)->default('page');
                $table->string('source', 20)->default('gsc');
                $table->unsignedBigInteger('gsc_clicks')->nullable();
                $table->unsignedBigInteger('gsc_impressions')->nullable();
                $table->decimal('gsc_ctr', 8, 6)->nullable();
                $table->decimal('gsc_avg_position', 8, 2)->nullable();
                $table->unsignedSmallInteger('serp_position')->nullable();
                $table->boolean('has_matching_focus_keyword')->default(false);
                $table->string('focus_keyword', 255)->nullable();
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamps();

                $table->unique(['keyword_inventory_item_id', 'normalized_url_hash'], 'kpa_item_url_hash_unique');
                $table->index(['website_id', 'keyword_inventory_item_id'], 'kpa_website_item_idx');
            });
        }

        if (! Schema::hasTable('keyword_serp_snapshots')) {
            Schema::create('keyword_serp_snapshots', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->foreignId('keyword_inventory_item_id')->constrained('keyword_inventory_items')->cascadeOnDelete();
                $table->string('provider', 60);
                $table->string('search_engine', 40)->default('google');
                $table->string('country', 10)->default('ID');
                $table->string('language', 10)->default('id');
                $table->string('location', 120)->nullable();
                $table->string('device', 20)->default('desktop');
                $table->unsignedSmallInteger('results_limit')->default(20);
                $table->string('status', 30)->default('completed');
                $table->unsignedSmallInteger('best_own_position')->nullable();
                $table->unsignedSmallInteger('own_pages_count')->default(0);
                $table->unsignedSmallInteger('competitors_count')->default(0);
                $table->text('error_message')->nullable();
                $table->timestamp('checked_at')->useCurrent();
                $table->timestamps();

                $table->index(['keyword_inventory_item_id', 'device', 'checked_at'], 'kss_item_device_checked_idx');
                $table->index(['website_id', 'checked_at'], 'kss_website_checked_idx');
            });
        }

        if (! Schema::hasTable('keyword_serp_results')) {
            Schema::create('keyword_serp_results', function (Blueprint $table) {
                $table->id();
                $table->foreignId('snapshot_id')->constrained('keyword_serp_snapshots')->cascadeOnDelete();
                $table->foreignId('keyword_inventory_item_id')->constrained('keyword_inventory_items')->cascadeOnDelete();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->unsignedSmallInteger('organic_position');
                $table->string('result_url', 2048);
                $table->string('domain', 190);
                $table->string('page_title', 500)->nullable();
                $table->text('snippet')->nullable();
                $table->string('result_type', 30)->default('organic');
                $table->string('category', 30)->default('other');
                $table->string('page_type', 40)->nullable();
                $table->boolean('is_tracked_competitor')->default(false);
                $table->boolean('is_ignored')->default(false);
                $table->timestamps();

                $table->index(['snapshot_id', 'organic_position'], 'ksr_snapshot_pos_idx');
                $table->index(['keyword_inventory_item_id', 'category'], 'ksr_item_category_idx');
            });
        }

        if (! Schema::hasTable('keyword_page_comparisons')) {
            Schema::create('keyword_page_comparisons', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->foreignId('keyword_inventory_item_id')->constrained('keyword_inventory_items')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('own_url', 2048);
                $table->json('competitor_urls');
                $table->json('own_crawl_data')->nullable();
                $table->json('competitor_crawl_data')->nullable();
                $table->json('comparison_signals')->nullable();
                $table->json('ai_analysis')->nullable();
                $table->string('status', 30)->default('completed');
                $table->timestamps();

                $table->index(['keyword_inventory_item_id', 'created_at'], 'kpc_item_created_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('keyword_page_comparisons');
        Schema::dropIfExists('keyword_serp_results');
        Schema::dropIfExists('keyword_serp_snapshots');
        Schema::dropIfExists('keyword_page_appearances');

        Schema::table('keyword_inventory_items', function (Blueprint $table) {
            foreach (['search_intent', 'best_own_position', 'own_pages_count', 'competitors_count', 'last_serp_checked_at'] as $col) {
                if (Schema::hasColumn('keyword_inventory_items', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        if (Schema::hasColumn('websites', 'crawl_settings')) {
            Schema::table('websites', function (Blueprint $table) {
                $table->dropColumn('crawl_settings');
            });
        }
    }
};
