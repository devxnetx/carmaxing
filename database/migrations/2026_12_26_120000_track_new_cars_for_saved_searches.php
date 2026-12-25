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
            $table->timestamp('first_published_at')->nullable()->after('published_at')->index();
        });

        Schema::table('saved_searches', function (Blueprint $table) {
            $table->timestamp('alerts_checked_at')->nullable()->after('last_match_count');
        });

        DB::table('listings')->whereNotNull('published_at')->update(['first_published_at' => DB::raw('published_at')]);

        // Existing searches start from now, so nobody gets an email about cars that are already online.
        DB::table('saved_searches')->update(['alerts_checked_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('saved_searches', function (Blueprint $table) {
            $table->dropColumn('alerts_checked_at');
        });

        Schema::table('listings', function (Blueprint $table) {
            $table->dropIndex(['first_published_at']);
            $table->dropColumn('first_published_at');
        });
    }
};
