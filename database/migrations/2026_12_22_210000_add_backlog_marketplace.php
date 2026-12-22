<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->string('video_url')->nullable();
            $table->string('vr_url')->nullable();
            $table->timestamp('quiet_mail_sent_at')->nullable();
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('watermark_photos')->default(true);
        });

        Schema::table('listing_images', function (Blueprint $table) {
            $table->string('path_original')->nullable();
        });

        Schema::table('saved_searches', function (Blueprint $table) {
            $table->date('auction_noted_on')->nullable();
        });

        DB::table('listings')->whereNull('video_url')->update(['has_video' => false]);
        DB::table('listings')->whereNull('vr_url')->update(['has_vr360' => false]);
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropColumn(['video_url', 'vr_url', 'quiet_mail_sent_at']);
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('watermark_photos');
        });

        Schema::table('listing_images', function (Blueprint $table) {
            $table->dropColumn('path_original');
        });

        Schema::table('saved_searches', function (Blueprint $table) {
            $table->dropColumn('auction_noted_on');
        });
    }
};
