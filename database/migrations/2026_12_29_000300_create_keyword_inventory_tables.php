<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('keyword_inventory_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
            $table->foreignId('article_id')->nullable()->constrained('articles')->nullOnDelete();
            $table->string('keyword', 255);
            $table->string('keyword_hash', 64);
            $table->text('page_url')->nullable();
            $table->string('category', 30)->default('uncategorized')->index();
            $table->string('status', 30)->default('active')->index();
            $table->string('data_source', 30)->default('manual')->index();
            $table->unsignedBigInteger('clicks')->nullable();
            $table->unsignedBigInteger('impressions')->nullable();
            $table->decimal('ctr', 8, 6)->nullable();
            $table->decimal('avg_position', 8, 2)->nullable();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['website_id', 'keyword_hash']);
            $table->index(['website_id', 'category', 'status']);
            $table->index(['website_id', 'clicks']);
            $table->index(['website_id', 'impressions']);
        });

        Schema::create('keyword_competitors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
            $table->foreignId('keyword_inventory_item_id')->constrained('keyword_inventory_items')->cascadeOnDelete();
            $table->string('provider', 60)->default('manual');
            $table->string('competitor_domain', 255);
            $table->text('competitor_url')->nullable();
            $table->decimal('position', 6, 2)->nullable();
            $table->string('location', 80)->nullable();
            $table->string('device', 30)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['website_id', 'keyword_inventory_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('keyword_competitors');
        Schema::dropIfExists('keyword_inventory_items');
    }
};
