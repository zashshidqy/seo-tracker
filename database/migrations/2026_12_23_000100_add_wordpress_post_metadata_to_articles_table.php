<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->unsignedBigInteger('wp_post_id')->nullable()->after('normalized_url_hash')->index();
            $table->string('wp_post_type', 64)->default('post')->after('wp_post_id')->index();
            $table->string('wp_post_status', 32)->default('publish')->after('wp_post_type')->index();
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropIndex(['wp_post_id']);
            $table->dropIndex(['wp_post_type']);
            $table->dropIndex(['wp_post_status']);
            $table->dropColumn(['wp_post_id', 'wp_post_type', 'wp_post_status']);
        });
    }
};
