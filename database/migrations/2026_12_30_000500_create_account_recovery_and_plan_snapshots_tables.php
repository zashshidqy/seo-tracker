<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'last_login_at')) {
                $table->timestamp('last_login_at')->nullable()->after('email_verified_at');
            }
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            if (! Schema::hasColumn('subscriptions', 'plan_snapshot')) {
                $table->json('plan_snapshot')->nullable()->after('custom_limits');
            }
        });

        Schema::create('support_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('master_admin_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('access_mode', 20)->default('read_only')->index();
            $table->text('reason');
            $table->timestamp('started_at');
            $table->timestamp('expires_at')->index();
            $table->timestamp('ended_at')->nullable()->index();
            $table->string('ended_reason', 40)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['master_admin_id', 'ended_at']);
        });

        Schema::create('account_recovery_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('target_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('initiated_by')->constrained('users')->cascadeOnDelete();
            $table->string('recovery_type', 40)->index();
            $table->string('status', 30)->default('pending_review')->index();
            $table->text('reason');
            $table->text('verification_evidence')->nullable();
            $table->string('proposed_email', 255)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('decision_notes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['target_user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_recovery_requests');
        Schema::dropIfExists('support_sessions');

        Schema::table('subscriptions', function (Blueprint $table): void {
            if (Schema::hasColumn('subscriptions', 'plan_snapshot')) {
                $table->dropColumn('plan_snapshot');
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'last_login_at')) {
                $table->dropColumn('last_login_at');
            }
        });
    }
};
