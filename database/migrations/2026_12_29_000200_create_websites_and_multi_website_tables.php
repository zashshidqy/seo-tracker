<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('websites', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 160);
            $table->string('domain', 255)->unique();
            $table->string('base_url', 255);
            $table->string('platform', 40)->default('generic')->index();
            $table->string('seo_plugin', 40)->default('none');
            $table->text('description')->nullable();
            $table->string('status', 30)->default('active')->index();
            $table->string('verification_method', 40)->nullable();
            $table->string('verification_token', 100)->nullable();
            $table->string('verification_status', 30)->default('unverified')->index();
            $table->timestamp('verified_at')->nullable();
            $table->string('gsc_property_url', 255)->nullable();
            $table->string('sitemap_url', 255)->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_sync_status', 30)->nullable();
            $table->text('last_sync_error')->nullable();
            $table->unsignedInteger('pages_count')->default(0);
            $table->unsignedInteger('articles_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('website_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('access_role', 30)->default('member');
            $table->timestamps();

            $table->unique(['website_id', 'user_id']);
        });

        if (! Schema::hasColumn('articles', 'website_id')) {
            Schema::table('articles', function (Blueprint $table): void {
                $table->foreignId('website_id')->nullable()->after('id')->constrained('websites')->nullOnDelete();
                $table->index(['website_id', 'is_active']);
            });
        }

        if (! Schema::hasColumn('gsc_connections', 'website_id')) {
            Schema::table('gsc_connections', function (Blueprint $table): void {
                $table->foreignId('website_id')->nullable()->after('id')->constrained('websites')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('gsc_sync_runs', 'website_id')) {
            Schema::table('gsc_sync_runs', function (Blueprint $table): void {
                $table->foreignId('website_id')->nullable()->after('id')->constrained('websites')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('gsc_sync_runs', 'website_id')) {
            Schema::table('gsc_sync_runs', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('website_id');
            });
        }

        if (Schema::hasColumn('gsc_connections', 'website_id')) {
            Schema::table('gsc_connections', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('website_id');
            });
        }

        if (Schema::hasColumn('articles', 'website_id')) {
            Schema::table('articles', function (Blueprint $table): void {
                $table->dropIndex(['website_id', 'is_active']);
                $table->dropConstrainedForeignId('website_id');
            });
        }

        Schema::dropIfExists('website_user');
        Schema::dropIfExists('websites');
    }
};
