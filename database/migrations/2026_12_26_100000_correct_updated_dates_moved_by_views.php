<?php

use App\Models\Listing;
use App\Services\ListingShowService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every view, phone tap and message used to set the ad's updated date, so the
 * real one is lost. The best date left is the last change that has its own
 * record: posted, published, archived, new price or new photo. A date only ever
 * moves back, and an ad nobody opened keeps the date it has.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('listings')
            ->where(fn ($query) => $query
                ->where('views_count', '>', 0)
                ->orWhere('phone_clicks_count', '>', 0)
                ->orWhere('inquiries_count', '>', 0))
            ->select(['id', 'created_at', 'published_at', 'archived_at', 'updated_at'])
            ->chunkById(500, function ($ads) {
                $ids = $ads->pluck('id');
                $prices = DB::table('listing_price_changes')->whereIn('listing_id', $ids)
                    ->groupBy('listing_id')->selectRaw('listing_id, MAX(created_at) as at')->pluck('at', 'listing_id');
                $photos = DB::table('listing_images')->whereIn('listing_id', $ids)
                    ->groupBy('listing_id')->selectRaw('listing_id, MAX(created_at) as at')->pluck('at', 'listing_id');

                foreach ($ads as $ad) {
                    // All of these are "Y-m-d H:i:s" in UTC, so they compare as text.
                    $last = collect([$ad->created_at, $ad->published_at, $ad->archived_at, $prices[$ad->id] ?? null, $photos[$ad->id] ?? null])
                        ->filter()
                        ->max();

                    if ($last === null || $ad->updated_at === null || $last >= $ad->updated_at) {
                        continue;
                    }

                    DB::table('listings')->where('id', $ad->id)->update(['updated_at' => $last]);
                    app(ListingShowService::class)->forget((new Listing)->forceFill(['id' => $ad->id]));
                }
            });
    }

    public function down(): void
    {
        // The dates this replaced were wrong, so there is nothing to put back.
    }
};
