<?php

namespace App\Http\Controllers;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Services\ProductEvents;
use App\Support\PhoneReveal;
use Illuminate\Http\JsonResponse;

class ListingPhoneClickController extends Controller
{
    public function store(Listing $listing): JsonResponse
    {
        abort_unless($listing->status === ListingStatus::Published && ! $listing->sellerSuspended(), 404);
        $answer = PhoneReveal::response($listing->contactPhone());

        $listing->countUp('phone_clicks_count');
        app(ProductEvents::class)->record(ProductEvents::PHONE, $listing->id, auth()->id(), app(ProductEvents::class)->source());

        return $answer;
    }
}
