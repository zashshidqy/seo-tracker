<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_daily_quotas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('usage_date');
            $table->unsignedInteger('daily_limit')->default(5);
            $table->unsignedInteger('reserved_credits')->default(0);
            $table->unsignedInteger('used_credits')->default(0);
            $table->unsignedInteger('cache_hits')->default(0);
            $table->unsignedInteger('failed_requests')->default(0);
            $table->unsignedInteger('rate_limited_requests')->default(0);
            $table->unsignedBigInteger('input_tokens')->default(0);
            $table->unsignedBigInteger('output_tokens')->default(0);
            $table->timestamp('last_request_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'usage_date'], 'ai_daily_quotas_user_date_unique');
            $table->index('usage_date', 'ai_daily_quotas_date_idx');
        });

        Schema::create('ai_user_quota_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('daily_credit_limit');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_user_quota_overrides');
        Schema::dropIfExists('ai_daily_quotas');
    }
};
