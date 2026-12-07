<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gsc_performance_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->constrained('gsc_connections')->cascadeOnDelete();
            $table->foreignId('sync_run_id')->nullable()->constrained('gsc_sync_runs')->nullOnDelete();
            $table->string('property_url', 2048);
            $table->char('property_hash', 64);
            $table->string('report_type', 30)->index();
            $table->date('start_date');
            $table->date('end_date');
            $table->json('dimension_schema');
            $table->json('dimensions');
            $table->char('dimensions_hash', 64);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->decimal('ctr', 12, 10)->default(0);
            $table->decimal('position', 12, 4)->nullable();
            $table->timestamps();

            $table->unique(
                ['connection_id', 'property_hash', 'report_type', 'start_date', 'end_date', 'dimensions_hash'],
                'gsc_perf_logical_row_unique'
            );
            $table->index(
                ['connection_id', 'report_type', 'start_date', 'end_date'],
                'gsc_perf_filter_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gsc_performance_rows');
    }
};
