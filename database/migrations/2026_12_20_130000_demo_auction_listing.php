<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('listings') || ! Schema::hasColumn('listings', 'pricing_type')) {
            return;
        }

        $userId = DB::table('users')->where('email', 'devxnetx@gmail.com')->value('id');

        if (! $userId) {
            return;
        }

        $listing = DB::table('listings')
            ->where('user_id', $userId)
            ->where('status', 'published')
            ->where('price_on_request', false)
            ->where('price', '>', 0)
            ->where(function ($query) {
                $query->whereNull('pricing_type')->orWhere('pricing_type', '!=', 'auction');
            })
            ->orderByDesc('id')
            ->first();

        if (! $listing) {
            return;
        }

        DB::table('listings')->where('id', $listing->id)->update([
            'pricing_type' => 'auction',
            'auction_start_price' => $listing->price,
            'auction_ends_at' => now()->addDays(14),
            'accepted_bid_id' => null,
            'price_on_request' => false,
            'price_negotiable' => false,
            'updated_at' => now(),
        ]);

        foreach (['bg', 'en'] as $locale) {
            Cache::forget("listing:show:{$listing->id}:{$locale}");
        }
    }

    public function down(): void
    {
        // The chosen car stays an auction. Reverting would guess its old price type.
    }
};
