<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('audits')) {
            Schema::table('audits', function (Blueprint $table): void {
                if (! Schema::hasColumn('audits', 'website_id')) {
                    $table->foreignId('website_id')->nullable()->after('company_id')->constrained()->nullOnDelete();
                }
                if (! Schema::hasColumn('audits', 'trigger_source')) {
                    $table->string('trigger_source', 40)->default('manual_recheck')->after('status');
                }
                if (! Schema::hasColumn('audits', 'crawler_version')) {
                    $table->string('crawler_version', 32)->nullable()->after('scoring_version');
                }
                if (! Schema::hasColumn('audits', 'content_fingerprint')) {
                    $table->string('content_fingerprint', 64)->nullable()->after('crawler_version');
                }
                if (! Schema::hasColumn('audits', 'dedup_key')) {
                    $table->string('dedup_key', 128)->nullable()->after('content_fingerprint');
                }

                $table->index(['article_id', 'status', 'created_at'], 'audits_article_status_created_idx');
                $table->index(['company_id', 'status'], 'audits_company_status_idx');
                $table->index(['dedup_key', 'status'], 'audits_dedup_status_idx');
            });
        }

        if (Schema::hasTable('articles')) {
            Schema::table('articles', function (Blueprint $table): void {
                if (! Schema::hasColumn('articles', 'content_fingerprint')) {
                    $table->string('content_fingerprint', 64)->nullable()->after('last_audited_at');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('articles') && Schema::hasColumn('articles', 'content_fingerprint')) {
            Schema::table('articles', function (Blueprint $table): void {
                $table->dropColumn('content_fingerprint');
            });
        }

        if (Schema::hasTable('audits')) {
            Schema::table('audits', function (Blueprint $table): void {
                $table->dropIndex('audits_article_status_created_idx');
                $table->dropIndex('audits_company_status_idx');
                $table->dropIndex('audits_dedup_status_idx');

                if (Schema::hasColumn('audits', 'website_id')) {
                    $table->dropConstrainedForeignId('website_id');
                }
                $cols = array_filter(['trigger_source', 'crawler_version', 'content_fingerprint', 'dedup_key'], static fn (string $c): bool => Schema::hasColumn('audits', $c));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
