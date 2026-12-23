<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('audits', 'deleted_at')) {
            Schema::table('audits', function (Blueprint $table) {
                $table->softDeletes();
                $table->index('deleted_at', 'audits_deleted_at_idx');
            });
        }

        if (! Schema::hasColumn('seo_issues', 'deleted_at')) {
            Schema::table('seo_issues', function (Blueprint $table) {
                $table->softDeletes();
                $table->index('deleted_at', 'seo_issues_deleted_at_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('seo_issues', 'deleted_at')) {
            Schema::table('seo_issues', function (Blueprint $table) {
                $table->dropIndex('seo_issues_deleted_at_idx');
                $table->dropSoftDeletes();
            });
        }

        if (Schema::hasColumn('audits', 'deleted_at')) {
            Schema::table('audits', function (Blueprint $table) {
                $table->dropIndex('audits_deleted_at_idx');
                $table->dropSoftDeletes();
            });
        }
    }
};
