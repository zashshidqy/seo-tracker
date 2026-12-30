<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('seo_improvement_logs')) {
            return;
        }

        Schema::create('seo_improvement_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('website_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seo_issue_id')->nullable()->constrained('seo_issues')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('baseline_audit_id')->nullable()->constrained('audits')->nullOnDelete();
            $table->foreignId('validated_audit_id')->nullable()->constrained('audits')->nullOnDelete();
            $table->string('issue_key', 100)->nullable();
            $table->string('action_taken', 255);
            $table->text('notes')->nullable();
            $table->timestamp('implemented_at');
            $table->timestamp('validated_at')->nullable();
            $table->json('before_snapshot')->nullable();
            $table->json('after_snapshot')->nullable();
            $table->string('outcome_status', 40)->default('pending_validation');
            $table->text('outcome_summary')->nullable();
            $table->timestamps();

            $table->index(['article_id', 'created_at']);
            $table->index(['company_id', 'outcome_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_improvement_logs');
    }
};
