<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gsc_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->constrained('gsc_connections')->cascadeOnDelete();
            $table->string('property_url', 2048);
            $table->string('report_type', 30)->default('web')->index();
            $table->date('start_date');
            $table->date('end_date');
            $table->json('dimension_schema');
            $table->string('data_state', 20)->default('final');
            $table->string('status', 20)->default('queued')->index();
            $table->unsignedInteger('rows_received')->default(0);
            $table->string('error_code', 80)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['connection_id', 'start_date', 'end_date'], 'gsc_sync_runs_conn_dates_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gsc_sync_runs');
    }
};
