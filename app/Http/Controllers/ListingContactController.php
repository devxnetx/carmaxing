<?php

namespace App\Http\Controllers;

use App\Enums\ListingStatus;
use App\Mail\ListingInquiryMail;
use App\Models\Listing;
use App\Models\ListingInquiry;
use App\Services\ProductEvents;
use App\Support\ActingProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class ListingContactController extends Controller
{
    public function store(Request $request, Listing $listing): RedirectResponse
    {
        abort_unless($listing->status === ListingStatus::Published && ! $listing->sellerSuspended(), 404);
        abort_if(ActingProfile::belongsToSeller($request->user(), $listing), 403);

        if (! $listing->acceptsContact()) {
            return back()->withErrors(['message' => __('messages.ad_expired_notice')]);
        }

        $data = $request->validate([
            'message' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $sellerEmail = $listing->sellerEmail();

        if (! $sellerEmail) {
            return back()->withErrors(['message' => __('messages.inquiry_no_seller_email')]);
        }

        Mail::to($sellerEmail)->locale($listing->user?->preferredLocale() ?? 'bg')->send(new ListingInquiryMail(
            $listing,
            $request->user(),
            $data['message'],
        ));

        ListingInquiry::query()->create([
            'listing_id' => $listing->id,
            'user_id' => $request->user()->id,
            'message' => $data['message'],
            'created_at' => now(),
        ]);

        $listing->countUp('inquiries_count');
        app(ProductEvents::class)->record(ProductEvents::MESSAGE, $listing->id, $request->user()->id, app(ProductEvents::class)->source($request));

        return back()->with('inquiry_sent', true);
    }
}
