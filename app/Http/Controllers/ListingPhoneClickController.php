<?php

namespace App\Http\Controllers;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Services\ProductEvents;
use Illuminate\Http\Response;

class ListingPhoneClickController extends Controller
{
    public function store(Listing $listing): Response
    {
        abort_unless($listing->status === ListingStatus::Published, 404);

        $listing->increment('phone_clicks_count');
        app(ProductEvents::class)->record(ProductEvents::PHONE, $listing->id, auth()->id(), app(ProductEvents::class)->source());

        return response()->noContent();
    }
}
