<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auction_lots', function (Blueprint $table) {
            // Stored in UTC, like every other time in the database.
            $table->dateTime('auction_ends_at')->nullable()->after('time_left_seconds')->index();
            $table->index('last_seen_at');
        });

        Schema::table('bid_cars_import_runs', function (Blueprint $table) {
            $table->timestamp('stale_alerted_at')->nullable();
        });

        DB::table('auction_lots')
            ->where('time_left_seconds', '>', 0)
            ->whereNotNull('last_seen_at')
            ->select(['id', 'last_seen_at', 'time_left_seconds'])
            ->chunkById(500, function ($lots) {
                foreach ($lots as $lot) {
                    DB::table('auction_lots')->where('id', $lot->id)->update([
                        'auction_ends_at' => Carbon::parse($lot->last_seen_at)->addSeconds((int) $lot->time_left_seconds),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('auction_lots', function (Blueprint $table) {
            $table->dropIndex(['auction_ends_at']);
            $table->dropIndex(['last_seen_at']);
            $table->dropColumn('auction_ends_at');
        });

        Schema::table('bid_cars_import_runs', function (Blueprint $table) {
            $table->dropColumn('stale_alerted_at');
        });
    }
};
