<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->string('focus_keyword_source', 20)
                ->default('none')
                ->after('focus_keyword')
                ->index();
            $table->string('yoast_focus_keyword', 255)
                ->nullable()
                ->after('focus_keyword_source');
            $table->string('manual_focus_keyword', 255)
                ->nullable()
                ->after('yoast_focus_keyword');
            $table->timestamp('focus_keyword_synced_at')
                ->nullable()
                ->after('manual_focus_keyword');
        });

        // Backfill existing articles safely: preserve any existing focus_keyword as manual fallback.
        DB::table('articles')
            ->whereNotNull('focus_keyword')
            ->whereRaw('TRIM(focus_keyword) != ?', [''])
            ->update([
                'focus_keyword_source' => 'manual',
                'manual_focus_keyword' => DB::raw('focus_keyword'),
            ]);
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropIndex(['focus_keyword_source']);
            $table->dropColumn([
                'focus_keyword_source',
                'yoast_focus_keyword',
                'manual_focus_keyword',
                'focus_keyword_synced_at',
            ]);
        });
    }
};
