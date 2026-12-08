<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_seo_analyses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('provider', 32)->default('gemini');
            $table->string('model', 100);
            $table->string('request_type', 40);
            $table->string('prompt_version', 32);
            $table->char('input_hash', 64);
            $table->boolean('included_gsc_queries')->default(false);
            $table->boolean('from_cache')->default(false);
            $table->boolean('credit_consumed')->default(false);
            $table->json('result_json')->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedInteger('total_tokens')->nullable();
            $table->string('status', 32);
            $table->string('error_code', 64)->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at'], 'ai_analyses_user_created_idx');
            $table->index(['article_id', 'created_at'], 'ai_analyses_article_created_idx');
            $table->index(['input_hash', 'status', 'created_at'], 'ai_analyses_cache_lookup_idx');
            $table->index(['status', 'created_at'], 'ai_analyses_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_seo_analyses');
    }
};
