<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('subscription_plans') && ! Schema::hasColumn('subscription_plans', 'billing_cycle')) {
            Schema::table('subscription_plans', function (Blueprint $table): void {
                $table->string('billing_cycle', 20)->default('monthly')->after('currency');
                $table->unsignedBigInteger('annual_price_amount')->default(0)->after('price_amount');
                $table->unsignedInteger('max_users')->nullable()->after('max_websites');
                $table->unsignedInteger('max_crawls_per_month')->nullable()->after('max_audits_per_month');
                $table->unsignedInteger('ai_credits_monthly')->nullable()->after('ai_credits_daily');
                $table->unsignedInteger('history_retention_days')->nullable()->after('sync_limit_daily');
                $table->string('status', 20)->default('active')->after('is_internal_plan')->index();
                $table->boolean('is_trial_plan')->default(false)->after('is_internal_plan');
                $table->unsignedSmallInteger('sort_order')->default(0)->after('is_active');
            });
        }

        if (Schema::hasTable('subscriptions') && ! Schema::hasColumn('subscriptions', 'billing_cycle')) {
            Schema::table('subscriptions', function (Blueprint $table): void {
                $table->string('billing_cycle', 20)->default('monthly')->after('status');
                $table->timestamp('grace_ends_at')->nullable()->after('ends_at');
                $table->timestamp('cancelled_at')->nullable()->after('grace_ends_at');
                $table->timestamp('suspended_at')->nullable()->after('cancelled_at');
                $table->boolean('auto_renew')->default(false)->after('suspended_at');
            });
        }

        Schema::create('add_ons', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('category', 40)->index();
            $table->unsignedBigInteger('price_amount')->default(0);
            $table->string('currency', 10)->default('IDR');
            $table->string('billing_cycle', 20)->default('monthly');
            $table->string('entitlement_key', 60)->nullable();
            $table->unsignedInteger('entitlement_increment')->nullable();
            $table->boolean('is_quantifiable')->default(true);
            $table->string('status', 20)->default('draft')->index();
            $table->boolean('is_active')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('company_add_ons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->foreignId('add_on_id')->constrained('add_ons')->restrictOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });

        Schema::create('usage_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('website_id')->nullable()->constrained('websites')->nullOnDelete();
            $table->string('metric_key', 40);
            $table->string('period_key', 16);
            $table->unsignedBigInteger('used_amount')->default(0);
            $table->timestamps();

            $table->unique(['company_id', 'website_id', 'metric_key', 'period_key'], 'usage_records_scope_unique');
            $table->index(['company_id', 'metric_key', 'period_key']);
        });

        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('invoice_number', 60)->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->string('status', 20)->default('pending')->index();
            $table->string('currency', 10)->default('IDR');
            $table->unsignedBigInteger('subtotal_amount')->default(0);
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('total_amount')->default(0);
            $table->string('billing_cycle', 20)->default('monthly');
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->json('metadata')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('provider', 40)->default('manual');
            $table->string('provider_reference', 120)->nullable();
            $table->string('idempotency_key', 120)->unique();
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedBigInteger('amount')->default(0);
            $table->string('currency', 10)->default('IDR');
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('usage_records');
        Schema::dropIfExists('company_add_ons');
        Schema::dropIfExists('add_ons');

        if (Schema::hasTable('subscriptions') && Schema::hasColumn('subscriptions', 'billing_cycle')) {
            Schema::table('subscriptions', function (Blueprint $table): void {
                $table->dropColumn(['billing_cycle', 'grace_ends_at', 'cancelled_at', 'suspended_at', 'auto_renew']);
            });
        }

        if (Schema::hasTable('subscription_plans') && Schema::hasColumn('subscription_plans', 'billing_cycle')) {
            Schema::table('subscription_plans', function (Blueprint $table): void {
                $table->dropColumn([
                    'billing_cycle',
                    'annual_price_amount',
                    'max_users',
                    'max_crawls_per_month',
                    'ai_credits_monthly',
                    'history_retention_days',
                    'status',
                    'is_trial_plan',
                    'sort_order',
                ]);
            });
        }
    }
};
