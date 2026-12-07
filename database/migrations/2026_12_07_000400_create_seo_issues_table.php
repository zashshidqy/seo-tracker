<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_id')->constrained('audits')->cascadeOnDelete();
            $table->string('issue_key', 80)->index();
            $table->string('severity', 20)->index();
            $table->string('status', 20)->default('open')->index();
            $table->string('title', 255);
            $table->text('description');
            $table->text('recommendation');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'severity'], 'seo_issues_status_severity_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_issues');
    }
};
