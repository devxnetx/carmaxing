<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->timestamp('auction_ending_notified_at')->nullable()->after('accepted_bid_id');
            $table->timestamp('auction_closed_notified_at')->nullable()->after('auction_ending_notified_at');
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropColumn(['auction_ending_notified_at', 'auction_closed_notified_at']);
        });
    }
};
