<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Ads now accept only euro. The ones saved in another currency get their price in euro, with their bids and price history. */
return new class extends Migration
{
    /** The fixed lev rate, and the European Central Bank's dollar rate of 16 December 2026. */
    private const PER_EURO = ['BGN' => 1.95583, 'USD' => 1.0704];

    public function up(): void
    {
        foreach (self::PER_EURO as $currency => $rate) {
            DB::table('listings')->where('currency', $currency)->orderBy('id')->select(['id', 'price', 'auction_start_price'])
                ->chunkById(200, function ($listings) use ($rate) {
                    DB::transaction(function () use ($listings, $rate) {
                        foreach ($listings as $listing) {
                            $this->convert($listing, $rate);
                        }
                    });
                });
        }

        // No rate is known for these, so their price is no longer shown.
        DB::table('listings')->where('currency', '!=', 'EUR')->update(['price_on_request' => true, 'price' => 0, 'currency' => 'EUR']);
    }

    public function down(): void {}

    private function convert(object $listing, float $rate): void
    {
        $euro = fn (?int $amount) => $amount === null ? null : (int) round($amount / $rate);

        DB::table('listings')->where('id', $listing->id)->update([
            'price' => $euro($listing->price),
            'auction_start_price' => $euro($listing->auction_start_price),
            'currency' => 'EUR',
        ]);

        foreach (DB::table('listing_bids')->where('listing_id', $listing->id)->get(['id', 'amount']) as $bid) {
            DB::table('listing_bids')->where('id', $bid->id)->update(['amount' => $euro($bid->amount)]);
        }

        foreach (DB::table('listing_price_changes')->where('listing_id', $listing->id)->get(['id', 'old_price', 'new_price']) as $change) {
            DB::table('listing_price_changes')->where('id', $change->id)->update([
                'old_price' => $euro($change->old_price),
                'new_price' => $euro($change->new_price),
            ]);
        }
    }
};
