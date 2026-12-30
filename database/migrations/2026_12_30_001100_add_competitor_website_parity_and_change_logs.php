<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('websites')) {
            Schema::table('websites', function (Blueprint $table): void {
                if (! Schema::hasColumn('websites', 'ownership_type')) {
                    $table->string('ownership_type', 20)->default('own')->after('company_id');
                }
                if (! Schema::hasColumn('websites', 'robots_status')) {
                    $table->string('robots_status', 40)->nullable()->after('sitemap_url');
                }
                if (! Schema::hasColumn('websites', 'weekly_monitoring_enabled')) {
                    $table->boolean('weekly_monitoring_enabled')->default(true)->after('robots_status');
                }
                if (! Schema::hasColumn('websites', 'last_crawled_at')) {
                    $table->timestamp('last_crawled_at')->nullable()->after('last_synced_at');
                }
                $table->index(['company_id', 'ownership_type', 'status'], 'websites_company_ownership_status_idx');
            });
        }

        if (Schema::hasTable('audits')) {
            Schema::table('audits', function (Blueprint $table): void {
                if (! Schema::hasColumn('audits', 'response_time_ms')) {
                    $table->unsignedInteger('response_time_ms')->nullable()->after('content_type');
                }
                if (! Schema::hasColumn('audits', 'html_size_bytes')) {
                    $table->unsignedInteger('html_size_bytes')->nullable()->after('response_time_ms');
                }
                if (! Schema::hasColumn('audits', 'page_metrics')) {
                    $table->json('page_metrics')->nullable()->after('html_size_bytes');
                }
            });
        }

        if (! Schema::hasTable('website_change_logs')) {
            Schema::create('website_change_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('website_id')->constrained()->cascadeOnDelete();
                $table->foreignId('article_id')->nullable()->constrained()->nullOnDelete();
                $table->string('page_url', 2048);
                $table->string('change_type', 60);
                $table->string('summary', 255);
                $table->text('previous_value')->nullable();
                $table->text('current_value')->nullable();
                $table->timestamp('detected_at');
                $table->timestamps();

                $table->index(['website_id', 'detected_at'], 'website_change_logs_website_detected_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('website_change_logs');

        if (Schema::hasTable('audits')) {
            Schema::table('audits', function (Blueprint $table): void {
                $cols = array_filter(['response_time_ms', 'html_size_bytes', 'page_metrics'], static fn (string $c): bool => Schema::hasColumn('audits', $c));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('websites')) {
            Schema::table('websites', function (Blueprint $table): void {
                $table->dropIndex('websites_company_ownership_status_idx');
                $cols = array_filter(['ownership_type', 'robots_status', 'weekly_monitoring_enabled', 'last_crawled_at'], static fn (string $c): bool => Schema::hasColumn('websites', $c));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
