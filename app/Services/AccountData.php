<?php

namespace App\Services;

use App\Models\EmailConsent;
use App\Models\Invoice;
use App\Models\Listing;
use App\Models\ListingBid;
use App\Models\ListingImage;
use App\Models\ListingInquiry;
use App\Models\Message;
use App\Models\Tender;
use App\Models\TenderBid;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\AppApi\PublicUrl;
use Illuminate\Support\Facades\Storage;

/** Everything a person gave us, in a file that another program can read (GDPR articles 15 and 20). */
class AccountData
{
    /** @return array<string, mixed> */
    public function for(User $user): array
    {
        $user->load(['company.region', 'socialAccounts']);
        $company = $user->company;

        return [
            'exported_at' => now()->toIso8601String(),
            'profile' => [
                ...$user->only(['name', 'email', 'phone', 'locale', 'theme', 'subscribe_price_digest', 'subscribe_new_listings_digest', 'subscribe_news', 'notify_favorites', 'notify_listing_tips', 'utm_source', 'utm_medium', 'utm_campaign']),
                'account_type' => $user->account_type?->value,
                'photo' => PublicUrl::storage($user->avatarUrl()),
                'created_at' => $user->created_at?->toIso8601String(),
                'sign_in_with' => $user->socialAccounts->pluck('provider')->all(),
            ],
            'company' => $company ? [
                ...$company->only(['name', 'description', 'phone', 'email', 'website', 'address', 'eik', 'vat_number', 'mol', 'city', 'working_hours', 'quick_replies']),
                'region' => $company->region?->name,
                'logo' => PublicUrl::storage($company->logoUrl()),
                'cover' => PublicUrl::storage($company->coverUrl()),
            ] : null,
            'listings' => Listing::query()->where('user_id', $user->id)->with(['images', 'features', 'region'])->orderBy('id')->get()
                ->map(fn (Listing $listing) => [
                    ...$listing->only(['id', 'title', 'description', 'price', 'currency', 'pricing_type', 'year', 'month', 'mileage', 'mileage_unit', 'fuel_type', 'engine_power_hp', 'transmission', 'body_type', 'color_exterior', 'vin', 'city', 'video_url', 'vr_url', 'views_count']),
                    'status' => $listing->status->value,
                    'region' => $listing->region?->name,
                    'features' => $listing->features->pluck('slug')->all(),
                    'photos' => $listing->images->map(fn (ListingImage $image) => PublicUrl::storage($image->url()))->all(),
                    'created_at' => $listing->created_at?->toIso8601String(),
                ])->all(),
            // Only what this person wrote. The other side's words are the other side's data.
            'messages' => Message::query()->where('user_id', $user->id)->with(['conversation.listing', 'attachments'])->orderBy('id')->get()
                ->map(fn (Message $message) => [
                    'listing' => $message->conversation?->listing?->title,
                    'text' => $message->body,
                    'photos' => $message->attachments->map(fn ($file) => PublicUrl::storage(Storage::disk('public')->url($file->path)))->all(),
                    'sent_at' => $message->created_at?->toIso8601String(),
                ])->all(),
            'inquiries' => ListingInquiry::query()->where('user_id', $user->id)->orderBy('id')->get(['listing_id', 'message', 'created_at'])->toArray(),
            'bids' => ListingBid::query()->where('user_id', $user->id)->orderBy('id')->get(['listing_id', 'amount', 'created_at'])->toArray(),
            'tenders' => Tender::query()->where('user_id', $user->id)->orderBy('id')->get(['reference_number', 'description', 'year', 'mileage', 'starting_price', 'status', 'created_at'])->toArray(),
            'tender_bids' => TenderBid::query()->where('user_id', $user->id)->orderBy('id')->get(['tender_id', 'amount', 'status', 'created_at'])->toArray(),
            'favorites' => $user->favorites()->with('listing')->get()
                ->map(fn ($favorite) => ['listing_id' => $favorite->listing_id, 'title' => $favorite->listing?->title])->all(),
            'saved_searches' => $user->savedSearches()->get(['name', 'filters', 'alert_enabled', 'created_at'])->toArray(),
            'email_choices' => EmailConsent::query()->where('user_id', $user->id)->orderBy('id')->get(['kind', 'granted', 'source', 'created_at'])->toArray(),
            'search_history' => $user->searchHistories()->get(['filters', 'searched_at'])->toArray(),
            'billing' => $user->billingProfile?->only(['customer_type', 'customer_name', 'eik', 'vat_number', 'mol', 'address', 'country_code']),
            'invoices' => Invoice::query()->where('user_id', $user->id)->where('is_sample', false)->orderBy('id')
                ->get(['number', 'issue_date', 'currency', 'net_cents', 'vat_cents', 'gross_cents', 'refunded_gross_cents', 'payment_method', 'customer_name', 'customer_address', 'customer_email'])->toArray(),
            'balance_cents' => (int) $user->wallet_balance_cents,
            'balance_history' => WalletTransaction::query()->where('user_id', $user->id)->orderBy('id')
                ->get(['direction', 'amount_cents', 'balance_after_cents', 'description', 'created_at'])->toArray(),
        ];
    }
}
