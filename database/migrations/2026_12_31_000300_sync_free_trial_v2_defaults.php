<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Safely align the seeded free_trial plan row to V2 single-source-of-truth defaults
     * (7 days, max 10 canonical articles) ONLY if it still carries legacy V1 defaults
     * (300 articles or 14 days). Never alters active customer subscription snapshots.
     */
    public function up(): void
    {
        if (! Schema::hasTable('subscription_plans')) {
            return;
        }

        $trial = DB::table('subscription_plans')->where('code', 'free_trial')->first();
        if ($trial === null) {
            return;
        }

        $needsSync = ((int) ($trial->max_articles ?? 0) === 300) || ((int) ($trial->duration_days ?? 0) === 14);
        if (! $needsSync) {
            return;
        }

        DB::table('subscription_plans')
            ->where('id', $trial->id)
            ->update([
                'description' => 'Masa percobaan 7 hari (maksimal 1 website & 10 artikel) untuk mengevaluasi fitur inti SEO TRACKER.',
                'duration_days' => 7,
                'trial_days' => 7,
                'max_websites' => 1,
                'max_articles' => 10,
                'max_audits_per_month' => 30,
                'max_crawls_per_month' => 30,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Non-destructive data alignment; intentionally no rollback mutation.
    }
};
