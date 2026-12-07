<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('articles')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('queued')->index();
            $table->decimal('seo_score', 5, 2)->nullable();
            $table->decimal('coverage_pct', 5, 2)->default(0);
            $table->string('scoring_version', 30)->default('1.0');
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('final_url')->nullable();
            $table->string('content_type', 150)->nullable();
            $table->string('error_code', 80)->nullable()->index();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['article_id', 'created_at'], 'audits_article_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audits');
    }
};
