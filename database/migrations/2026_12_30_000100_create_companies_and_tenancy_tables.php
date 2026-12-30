<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 160);
            $table->string('slug', 160)->unique();
            $table->string('status', 30)->default('active')->index();
            $table->boolean('is_internal')->default(false)->index();
            $table->string('billing_email', 255)->nullable();
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->json('settings')->nullable();
            $table->timestamp('onboarding_completed_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->text('suspension_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('company_memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 30)->default('seo_staff')->index();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'user_id']);
        });

        Schema::create('company_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('email', 255);
            $table->string('role', 30)->default('seo_staff');
            $table->string('token_hash', 64)->unique();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'email']);
        });

        if (! Schema::hasColumn('users', 'is_master_admin')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('is_master_admin')->default(false)->after('is_active')->index();
                $table->foreignId('active_company_id')->nullable()->after('is_master_admin')->constrained('companies')->nullOnDelete();
            });
        }

        $tenantTables = [
            'websites',
            'articles',
            'audits',
            'seo_issues',
            'gsc_connections',
            'gsc_sync_runs',
            'keyword_inventory_items',
            'subscriptions',
        ];

        foreach ($tenantTables as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'company_id')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->foreignId('company_id')->nullable()->after('id')->constrained('companies')->nullOnDelete();
                    $table->index('company_id');
                });
            }
        }

        if (Schema::hasTable('activity_logs') && ! Schema::hasColumn('activity_logs', 'company_id')) {
            Schema::table('activity_logs', function (Blueprint $table): void {
                $table->foreignId('company_id')->nullable()->after('user_id')->constrained('companies')->nullOnDelete();
                $table->boolean('is_platform_event')->default(false)->after('company_id')->index();
                $table->index('company_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('activity_logs') && Schema::hasColumn('activity_logs', 'company_id')) {
            Schema::table('activity_logs', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('company_id');
                $table->dropColumn('is_platform_event');
            });
        }

        $tenantTables = [
            'subscriptions',
            'keyword_inventory_items',
            'gsc_sync_runs',
            'gsc_connections',
            'seo_issues',
            'audits',
            'articles',
            'websites',
        ];

        foreach ($tenantTables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'company_id')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropConstrainedForeignId('company_id');
                });
            }
        }

        if (Schema::hasColumn('users', 'active_company_id')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('active_company_id');
                $table->dropColumn('is_master_admin');
            });
        }

        Schema::dropIfExists('company_invitations');
        Schema::dropIfExists('company_memberships');
        Schema::dropIfExists('companies');
    }
};
