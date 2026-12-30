<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('websites')) {
            Schema::table('websites', function (Blueprint $table): void {
                if (! Schema::hasColumn('websites', 'discovery_classification')) {
                    $table->string('discovery_classification', 40)->nullable()->after('ownership_type');
                }
                if (! Schema::hasColumn('websites', 'discovery_confidence')) {
                    $table->string('discovery_confidence', 20)->nullable()->after('discovery_classification');
                }
                if (! Schema::hasColumn('websites', 'discovery_source')) {
                    $table->string('discovery_source', 60)->nullable()->after('discovery_confidence');
                }
                if (! Schema::hasColumn('websites', 'discovery_overlap_count')) {
                    $table->unsignedInteger('discovery_overlap_count')->default(0)->after('discovery_source');
                }
                if (! Schema::hasColumn('websites', 'discovery_reason')) {
                    $table->string('discovery_reason', 255)->nullable()->after('discovery_overlap_count');
                }
                if (! Schema::hasColumn('websites', 'discovery_status')) {
                    $table->string('discovery_status', 30)->nullable()->after('discovery_reason');
                }
                if (! Schema::hasColumn('websites', 'is_excluded')) {
                    $table->boolean('is_excluded')->default(false)->after('discovery_status');
                }
                if (! Schema::hasColumn('websites', 'discovered_keywords')) {
                    $table->json('discovered_keywords')->nullable()->after('is_excluded');
                }
            });
        }

        if (! Schema::hasTable('competitor_discovery_runs')) {
            Schema::create('competitor_discovery_runs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('website_id')->constrained()->cascadeOnDelete();
                $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status', 30)->default('queued');
                $table->string('discovery_source', 60)->nullable();
                $table->unsignedInteger('keywords_analyzed')->default(0);
                $table->unsignedInteger('candidates_found')->default(0);
                $table->unsignedInteger('competitors_created')->default(0);
                $table->json('source_diagnostics')->nullable();
                $table->text('error_message')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->index(['website_id', 'created_at'], 'comp_discovery_runs_website_created_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('competitor_discovery_runs');

        if (Schema::hasTable('websites')) {
            Schema::table('websites', function (Blueprint $table): void {
                $cols = array_filter([
                    'discovery_classification',
                    'discovery_confidence',
                    'discovery_source',
                    'discovery_overlap_count',
                    'discovery_reason',
                    'discovery_status',
                    'is_excluded',
                    'discovered_keywords',
                ], static fn (string $c): bool => Schema::hasColumn('websites', $c));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
