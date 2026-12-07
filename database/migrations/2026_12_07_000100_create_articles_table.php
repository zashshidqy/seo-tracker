<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('title', 500)->nullable();
            $table->text('url');
            $table->string('normalized_url', 2048);
            $table->char('normalized_url_hash', 64)->unique();
            $table->string('focus_keyword', 255)->nullable();
            $table->string('source', 30)->default('manual')->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('last_audited_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('articles');
    }
};
