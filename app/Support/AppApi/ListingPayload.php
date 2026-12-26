<?php

namespace App\Support\AppApi;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\ListingPart;
use App\Models\User;
use App\Services\MarketValueService;
use App\Services\PartsForSale;
use App\Services\PlatformSettings;
use App\Services\VideoLink;
use App\Support\ActingProfile;
use App\Support\CarColors;
use App\Support\CarParts;
use App\Support\HtmlToPlainText;
use App\Support\LeasingEstimate;
use App\Support\ListingPresenter;
use App\Support\LocationCatalog;
use App\Support\Money;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;

class ListingPayload
{
    /** @param  list<int>  $favoritedIds */
    public static function page(LengthAwarePaginator $page, array $favoritedIds): array
    {
        self::loadCardRelations($page->getCollection());
        $favorited = array_fill_keys($favoritedIds, true);

        return [
            'data' => $page->getCollection()
                ->map(fn (Listing $listing) => self::card($listing, isset($favorited[$listing->id])))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ];
    }

    public static function card(Listing $listing, bool $favorited): array
    {
        return [
            'id' => $listing->id,
            'title' => $listing->composeDisplayTitle(),
            'year' => $listing->year,
            'price' => $listing->showsNegotiablePrice() ? null : (int) $listing->price,
            'currency' => $listing->currency,
            // Lev prices are gone. App versions that still know this field hide the lev line when it is null.
            'price_bgn' => null,
            'price_on_request' => $listing->showsNegotiablePrice(),
            'price_negotiable' => (bool) $listing->price_negotiable,
            'price_change' => self::priceChange($listing),
            'for_parts' => (bool) $listing->for_parts,
            'parts_count' => $listing->for_parts ? $listing->parts->reject->isSold()->count() : null,
            'price_includes_vat' => $listing->priceIncludesVat(),
            'pricing_type' => $listing->displayPricingType(),
            'auction_ends_at' => $listing->isAuction() ? $listing->auction_ends_at?->toIso8601String() : null,
            'mileage' => $listing->mileage,
            'fuel_type' => $listing->fuel_type,
            'fuel_label' => ListingPresenter::fuelLabel($listing->fuel_type),
            'transmission' => $listing->transmission,
            'transmission_label' => ListingPresenter::transmissionLabel($listing->transmission),
            'engine_power_hp' => $listing->engine_power_hp,
            'engine_displacement_cc' => $listing->engine_displacement_cc,
            'euro_label' => ListingPresenter::euroLabel($listing->euro_standard),
            'spec_line' => ListingPresenter::specLine($listing),
            'ad_name' => $listing->ad_name,
            'location' => $listing->locationLabel(),
            'city' => $listing->city,
            'brand' => [
                'id' => $listing->brand_id,
                'name' => $listing->brandLabel() ?: null,
            ],
            'model' => [
                'id' => $listing->model_id,
                'name' => $listing->modelLabel() ?: null,
            ],
            'thumbnail_url' => PublicUrl::storage($listing->images->first()?->url('medium')),
            'images' => $listing->images->take(4)->map(fn (ListingImage $image) => [
                'id' => $image->id,
                'thumb_url' => PublicUrl::storage($image->url('thumb')),
                'medium_url' => PublicUrl::storage($image->url('medium')),
            ])->values()->all(),
            'image_count' => $listing->images->count(),
            'feature_names' => $listing->relationLoaded('features')
                ? $listing->features->take(5)->map(fn ($feature) => $feature->name)->values()->all()
                : [],
            'posted_label' => self::postedLabel($listing),
            'is_new' => $listing->isNewAd(),
            'favorited' => $favorited,
            'expired' => $listing->status === ListingStatus::Published && $listing->adExpired(),
            'published_at' => $listing->published_at?->toIso8601String(),
            'list_key' => (string) ($listing->getAttribute('promotion_list_key') ?: $listing->id),
            'promotion' => self::promotion($listing),
            'seller' => self::seller($listing),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function parts(Listing $listing): array
    {
        return $listing->for_parts ? $listing->sortedParts()->map(fn (ListingPart $part) => self::part($part))->all() : [];
    }

    /** @return array{code: string, name: string, icon: string, price: ?int, sold: bool}|null */
    public static function part(?ListingPart $part): ?array
    {
        return $part ? [
            'code' => $part->part,
            'name' => $part->name(),
            'icon' => CarParts::icon($part->part),
            'price' => $part->price,
            'sold' => $part->isSold(),
        ] : null;
    }

    /** @return array{type: string, id: ?int, name: ?string, is_verified: bool} */
    private static function seller(Listing $listing): array
    {
        return [
            'type' => $listing->company_id ? 'company' : 'private',
            'id' => $listing->company_id,
            'name' => $listing->company?->name,
            'is_verified' => (bool) $listing->company?->isVerifiedDealer(),
        ];
    }

    /** @return array{old_price: int, new_price: int}|null */
    private static function priceChange(Listing $listing): ?array
    {
        $change = $listing->shownPriceChange();

        return $change ? ['old_price' => $change->old_price, 'new_price' => $change->new_price] : null;
    }

    /** @return array{name: string, border_color: string, ends_at: ?string}|null */
    private static function promotion(Listing $listing): ?array
    {
        $highlight = $listing->promotionHighlight();

        if (! $highlight) {
            return null;
        }

        return [
            'name' => $highlight['name'],
            'border_color' => $highlight['border_color'],
            'ends_at' => $listing->activePromotion?->ends_at?->toIso8601String(),
        ];
    }

    public static function editor(Listing $listing): array
    {
        $listing->loadMissing(['images', 'features']);
        $bulgaria = LocationCatalog::isBulgaria($listing->country_code);

        return [
            'id' => $listing->id,
            'status' => $listing->status?->value,
            'brand_id' => $listing->brand_id,
            'model_id' => $listing->model_id,
            'custom_brand' => $listing->custom_brand,
            'custom_model' => $listing->custom_model,
            'car_variant' => $listing->car_variant,
            'modification_id' => $listing->modification_id,
            'for_parts' => (bool) $listing->for_parts,
            'can_sell_parts' => PartsForSale::allowed(auth('sanctum')->user(), $listing),
            'parts' => self::parts($listing),
            'year' => $listing->year ? (int) $listing->year : null,
            'mileage' => $listing->mileage,
            'description' => $listing->description,
            'pricing_type' => $listing->displayPricingType(),
            'price' => match ($listing->displayPricingType()) {
                'negotiable' => null,
                'auction' => (int) ($listing->auction_start_price ?: $listing->price),
                default => (int) $listing->price,
            },
            'auction_start_price' => $listing->auction_start_price ? (int) $listing->auction_start_price : null,
            'auction_over' => $listing->auctionCanRestart(),
            'price_on_request' => $listing->showsNegotiablePrice(),
            'price_negotiable' => (bool) $listing->price_negotiable,
            'location_type' => $bulgaria ? 'bg' : 'abroad',
            'region_id' => $listing->region_id,
            'city' => $listing->city,
            'country_code' => $bulgaria ? null : $listing->country_code,
            'fuel_type' => $listing->fuel_type,
            'transmission' => $listing->transmission,
            'drivetrain' => $listing->drivetrain,
            'body_type' => $listing->body_type,
            'condition' => $listing->condition ?: 'used',
            'engine_power_hp' => $listing->engine_power_hp,
            'engine_displacement_cc' => $listing->engine_displacement_cc,
            'color_exterior' => CarColors::label($listing->color_exterior),
            'color_interior' => CarColors::label($listing->color_interior),
            'doors' => $listing->doors,
            'seats' => $listing->seats,
            'euro_standard' => $listing->euro_standard,
            'vin' => $listing->vin,
            'video_url' => $listing->video_url,
            'vr_url' => $listing->vr_url,
            'features' => $listing->features->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'images' => $listing->images->map(fn (ListingImage $image) => [
                'id' => $image->id,
                'url' => PublicUrl::storage($image->url('thumb')),
                'original_url' => $image->path_original
                    ? PublicUrl::page(URL::temporarySignedRoute('app.photos.original', now()->addHours(12), ['image' => $image->id], absolute: false))
                    : null,
            ])->values()->all(),
        ];
    }

    /** @param  Collection<int, mixed>  $listings */
    public static function loadCardRelations(Collection $listings): void
    {
        $models = $listings->filter(fn ($listing) => $listing instanceof Listing)->values();
        if ($models->isEmpty()) {
            return;
        }

        $records = new \Illuminate\Database\Eloquent\Collection($models->all());
        $records->load('features');
        $records->loadMissing(['company', 'latestPriceChange']);
        $records->each(fn (Listing $listing) => $listing->unsetRelation('images'));
        $records->load('images');
    }

    private static function postedLabel(Listing $listing): ?string
    {
        $postedAt = $listing->published_at ?? $listing->created_at;
        if ($postedAt === null) {
            return null;
        }

        $label = __('messages.listing_posted_ago', [
            'time' => $postedAt->copy()->locale(app()->getLocale())->diffForHumans(),
        ]);

        if ($listing->updated_at && $listing->updated_at->gt($postedAt->copy()->addMinute())) {
            $label .= ', '.__('messages.listing_updated_ago', [
                'time' => $listing->updated_at->copy()->locale(app()->getLocale())->diffForHumans(),
            ]);
        }

        return $label;
    }

    /** @param  list<array<string, mixed>>  $similar
     * @param  list<array<string, mixed>>  $dealerListings
     */
    public static function detail(Listing $listing, bool $favorited, array $similar = [], array $dealerListings = []): array
    {
        $listing->loadMissing(['features.category', 'company', 'user', 'images', 'priceChanges']);

        return [
            ...self::card($listing, $favorited),
            'ad_name' => $listing->ad_name,
            'vehicle_name' => $listing->vehicleName(),
            'description' => HtmlToPlainText::convert($listing->description),
            'mileage_unit' => $listing->mileage_unit,
            'engine_power_hp' => $listing->engine_power_hp,
            'engine_displacement_cc' => $listing->engine_displacement_cc,
            'drivetrain' => $listing->drivetrain,
            'drivetrain_label' => ListingPresenter::drivetrainLabel($listing->drivetrain),
            'body_type' => $listing->body_type,
            'body_label' => ListingPresenter::bodyLabel($listing->body_type),
            'color_exterior' => CarColors::label($listing->color_exterior),
            'color_interior' => CarColors::label($listing->color_interior),
            'doors' => $listing->doors,
            'seats' => $listing->seats,
            'euro_standard' => $listing->euro_standard,
            'euro_label' => ListingPresenter::euroLabel($listing->euro_standard),
            'registration_type' => $listing->registration_type,
            'registration_label' => ListingPresenter::registrationLabel($listing->registration_type),
            'condition' => $listing->condition,
            'condition_label' => match ($listing->condition) {
                'new' => __('messages.condition_new'),
                'used' => __('messages.condition_used'),
                default => null,
            },
            'modification' => $listing->modification_name,
            'parts' => self::parts($listing),
            'vin' => $listing->vin,
            'has_vin' => $listing->has_vin,
            'wltp_consumption' => $listing->wltp_consumption,
            'battery_capacity_kwh' => $listing->battery_capacity_kwh,
            'warranty_until' => $listing->warranty_until?->toDateString(),
            'first_registration_date' => $listing->first_registration_date?->toDateString(),
            'images' => $listing->images->map(fn (ListingImage $image) => [
                'id' => $image->id,
                'thumb_url' => PublicUrl::storage($image->url('thumb')),
                'medium_url' => PublicUrl::storage($image->url('medium')),
                'large_url' => PublicUrl::storage($image->url('large')),
                'width' => $image->width,
                'height' => $image->height,
            ])->values()->all(),
            'has_video' => (bool) $listing->has_video,
            'has_vr360' => (bool) $listing->has_vr360,
            'video_url' => $listing->video_url,
            'video_embed' => VideoLink::embed($listing->video_url),
            'vr_url' => $listing->vr_url,
            'views_count' => (int) $listing->views_count,
            'ad_number' => $listing->displayAdNumber(),
            'updated_at' => $listing->updated_at?->toIso8601String(),
            'price_history' => ($listing->showsPriceHistory() ? $listing->priceChanges : collect())->map(fn ($change) => [
                'old_price' => (int) $change->old_price,
                'new_price' => (int) $change->new_price,
                'changed_at' => $change->created_at?->toIso8601String(),
            ])->values()->all(),
            'market_estimate' => app(MarketValueService::class)->estimate($listing),
            'leasing' => $listing->hasFixedPrice() && ! $listing->for_parts && ! $listing->isAuction() ? [
                ...LeasingEstimate::settings(),
                // Installed apps from before CAR-68 can only calculate for a bank from this list.
                'banks' => [[
                    'slug' => 'example',
                    'name' => __('messages.leasing_example'),
                    'annual_rate' => LeasingEstimate::settings()['default_annual_rate'],
                    'min_down_payment' => 0,
                    'max_months' => (int) config('leasing.max_months'),
                ]],
            ] : null,
            'features' => $listing->features->map(fn ($feature) => [
                'id' => $feature->id,
                'name' => $feature->name,
                'category' => $feature->category?->name,
            ])->values()->all(),
            'seller' => [
                ...self::seller($listing),
                // Never the number itself: see PhoneReveal.
                'phone' => null,
                'has_phone' => $listing->acceptsContact() && filled($listing->contactPhone()),
                'logo_url' => PublicUrl::storage($listing->company?->logoUrl()),
                'listings_count' => $listing->company_id
                    ? $listing->company?->listings_count
                    : $listing->user?->listings_count,
                'city' => $listing->company?->city,
            ],
            'web_url' => PublicUrl::page(route('listings.show', $listing)),
            'similar' => $similar,
            'dealer_listings' => $dealerListings,
        ];
    }

    /** @return array{pricing_type: string, auction: ?array<string, mixed>, bids: list<array<string, mixed>>} */
    public static function auctionState(Listing $listing, ?User $viewer): array
    {
        $type = $listing->displayPricingType();

        if ($type !== 'auction') {
            return [
                'pricing_type' => $type,
                'auction' => null,
                'bids' => [],
            ];
        }

        $bids = [];
        if (self::owns($viewer, $listing)) {
            $listing->loadMissing(['bids.user']);
            $bids = $listing->bids
                ->sortByDesc(fn ($bid) => sprintf('%012d-%012d', (int) $bid->amount, (int) $bid->id))
                ->values()
                ->map(fn ($bid) => [
                    'id' => $bid->id,
                    'amount' => (int) $bid->amount,
                    'amount_label' => number_format((int) $bid->amount).' '.__('messages.eur'),
                    'accepted' => $bid->accepted_at !== null || (int) $listing->accepted_bid_id === (int) $bid->id,
                    'accept_url' => route('listings.bids.accept', [$listing, $bid]),
                    'created_at' => $bid->created_at?->toIso8601String(),
                    'ago' => $bid->created_at?->locale(app()->getLocale())->diffForHumans(),
                    'user' => [
                        'name' => $bid->user?->name,
                        'phone' => $bid->user?->phone,
                        'avatar_url' => PublicUrl::storage($bid->user?->avatarUrl()),
                    ],
                ])
                ->all();
        }

        $secondsLeft = $listing->auction_ends_at && $listing->auction_ends_at->isFuture()
            ? (int) abs(now()->diffInSeconds($listing->auction_ends_at))
            : 0;
        $open = $listing->auctionIsOpen();

        return [
            'pricing_type' => 'auction',
            'auction' => [
                'ends_at' => $listing->auction_ends_at?->toIso8601String(),
                'start_price' => (int) ($listing->auction_start_price ?? 0),
                'current_price' => $listing->currentPriceAmount(),
                'minimum_bid' => $listing->nextBidMinimum(),
                'open' => $open,
                'accepted' => (bool) $listing->accepted_bid_id,
                'share_text' => $open ? $listing->shareText() : null,
                'poll_interval_ms' => self::auctionPollInterval($secondsLeft, $open),
            ],
            'bids' => $bids,
        ];
    }

    public static function auctionPollInterval(int $secondsLeft, bool $open): int
    {
        if (! $open) {
            return 0;
        }

        if ($secondsLeft <= 120) {
            return 2000;
        }

        if ($secondsLeft <= 3600) {
            return 5000;
        }

        return 15000;
    }

    public static function auctionPollIntervalFor(Listing $listing): int
    {
        $secondsLeft = $listing->auction_ends_at && $listing->auction_ends_at->isFuture()
            ? (int) abs(now()->diffInSeconds($listing->auction_ends_at))
            : 0;

        return self::auctionPollInterval($secondsLeft, $listing->auctionIsOpen());
    }

    /** @return array<string, mixed> */
    public static function auctionPoll(Listing $listing, ?User $viewer): array
    {
        $listing->refresh();
        $listing->unsetRelation('bids');

        $state = self::auctionState($listing, $viewer);
        $price = (int) ($state['auction']['current_price'] ?? 0);
        $isOwner = self::owns($viewer, $listing);

        return [
            'price' => $price,
            'price_label' => number_format($price).' '.__('messages.eur'),
            'poll_interval_ms' => (int) ($state['auction']['poll_interval_ms'] ?? 0),
            'auction' => $state['auction'],
            'bids' => $isOwner ? $state['bids'] : null,
            'notice' => self::auctionNotice($listing, $viewer),
        ];
    }

    /** @return ?array{tone: string, text: string} */
    private static function auctionNotice(Listing $listing, ?User $viewer): ?array
    {
        if ($listing->auctionIsOpen()) {
            return null;
        }

        if ($listing->accepted_bid_id) {
            $winnerId = $listing->bids()->whereKey($listing->accepted_bid_id)->value('user_id');
            if ($viewer && (int) $winnerId === (int) $viewer->id) {
                return ['tone' => 'win', 'text' => __('messages.auction_you_won')];
            }

            if (self::owns($viewer, $listing)) {
                return null;
            }

            return ['tone' => 'ended', 'text' => __('messages.auction_seller_accepted')];
        }

        if (self::owns($viewer, $listing)) {
            return ['tone' => 'ended', 'text' => __('messages.auction_closed_seller')];
        }

        return ['tone' => 'ended', 'text' => __('messages.auction_over_pending')];
    }

    private static function owns(?User $viewer, Listing $listing): bool
    {
        return ActingProfile::managesListing($viewer, $listing);
    }

    public static function user(User $user): array
    {
        $user->loadMissing('company');
        $company = $user->company;
        $acting = ActingProfile::company($user);
        $principal = $acting ? (ActingProfile::principal($user) ?? $user) : $user;
        $cents = (int) ($acting ? $principal->wallet_balance_cents : $user->wallet_balance_cents);
        $pending = ActingProfile::pendingInvite($user);
        $companyAccount = $user->isCompany();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'wallet_balance_cents' => $cents,
            'wallet_balance_label' => Money::euros($cents),
            'can_top_up' => ActingProfile::canUseWallet($user),
            'can_spend' => ActingProfile::canSpend($user),
            'acting' => $acting ? [
                'type' => 'company',
                'id' => $acting->id,
                'name' => $acting->name,
                'logo_url' => PublicUrl::storage($acting->logoUrl()),
                'owner' => (int) $acting->user_id === (int) $user->id,
            ] : [
                'type' => $companyAccount ? 'company' : 'personal',
                'id' => null,
                'name' => $user->name,
                'logo_url' => PublicUrl::storage($user->avatarUrl()),
                'owner' => $companyAccount,
            ],
            'profiles' => ActingProfile::profiles($user),
            'pending_invite' => $pending && $pending->company ? [
                'id' => $pending->id,
                'company_name' => $pending->company->name,
                'logo_url' => PublicUrl::storage($pending->company->logoUrl()),
                'message' => __('messages.staff_invite_screen', ['company' => $pending->company->name]),
            ] : null,
            'can_switch' => ActingProfile::canSwitch($user),
            'avatar_url' => PublicUrl::storage($user->avatarUrl()),
            'account_type' => $user->account_type?->value,
            'locale' => $user->locale,
            'needs_onboarding' => $user->needsOnboarding(),
            'tenders_enabled' => app(PlatformSettings::class)->tendersEnabled(),
            'company' => $company ? [
                'id' => $company->id,
                'name' => $company->name,
                'slug' => $company->slug,
                'phone' => $company->phone,
                'city' => $company->city,
                'address' => $company->address,
                'eik' => $company->eik,
                'vat_number' => $company->vat_number,
                'mol' => $company->mol,
            ] : null,
            'subscriptions' => [
                'price_digest' => (bool) $user->subscribe_price_digest,
                'new_listings' => (bool) $user->subscribe_new_listings_digest,
                'news' => (bool) $user->subscribe_news,
                'favorites' => (bool) $user->notify_favorites,
                'listing_tips' => (bool) $user->notify_listing_tips,
            ],
        ];
    }
}
