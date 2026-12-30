<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('wizard_drafts')) {
            Schema::create('wizard_drafts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
                $table->string('wizard_key', 100);
                $table->unsignedTinyInteger('current_step')->default(1);
                $table->json('payload');
                $table->timestamps();

                $table->unique(['user_id', 'wizard_key']);
                $table->index(['company_id', 'wizard_key']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wizard_drafts');
    }
};
