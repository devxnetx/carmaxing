<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->string('pricing_type', 20)->default('fixed')->after('price_on_request');
            $table->unsignedInteger('auction_start_price')->nullable()->after('pricing_type');
            $table->timestamp('auction_ends_at')->nullable()->after('auction_start_price');
            $table->unsignedBigInteger('accepted_bid_id')->nullable()->after('auction_ends_at');
        });

        Schema::create('listing_bids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->index(['listing_id', 'amount']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_bids');

        Schema::table('listings', function (Blueprint $table) {
            $table->dropColumn(['pricing_type', 'auction_start_price', 'auction_ends_at', 'accepted_bid_id']);
        });
    }
};
