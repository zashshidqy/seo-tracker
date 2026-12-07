<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_id')->constrained('audits')->cascadeOnDelete();
            $table->string('category', 40)->index();
            $table->string('check_key', 80)->index();
            $table->string('status', 25)->index();
            $table->decimal('score_awarded', 6, 2)->default(0);
            $table->decimal('score_possible', 6, 2)->default(0);
            $table->json('details')->nullable();
            $table->text('message');
            $table->text('recommendation')->nullable();
            $table->timestamps();

            $table->unique(['audit_id', 'check_key'], 'audit_checks_audit_check_key_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_checks');
    }
};
