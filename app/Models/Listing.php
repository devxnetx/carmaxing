<?php

namespace App\Models;

use App\Enums\ListingStatus;
use App\Models\Concerns\HasCustomVehicleName;
use App\Services\AuctionNotifier;
use App\Services\ListingChat;
use App\Services\ListingLifecycle;
use App\Support\AppApi\AppFeatures;
use App\Support\CarParts;
use App\Support\LocationCatalog;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Listing extends Model
{
    use HasCustomVehicleName;

    /** @var array<int, Lock> */
    private static array $numberLocks = [];

    protected $fillable = [
        'user_id', 'company_id', 'brand_id', 'model_id', 'custom_brand', 'custom_model', 'car_variant', 'modification_id', 'modification_name', 'generation', 'ad_name', 'title', 'slug', 'description',
        'status', 'price', 'currency', 'price_negotiable', 'price_on_request', 'pricing_type', 'for_parts',
        'auction_start_price', 'auction_ends_at', 'accepted_bid_id',
        'auction_ending_notified_at', 'auction_closed_notified_at', 'year', 'month', 'mileage',
        'mileage_unit', 'fuel_type', 'engine_power_hp', 'engine_displacement_cc',
        'transmission', 'drivetrain', 'body_type', 'color_exterior', 'color_interior',
        'doors', 'seats', 'euro_standard', 'registration_type', 'vin', 'region_id',
        'city', 'latitude', 'longitude', 'country_code', 'condition', 'warranty_until', 'wltp_consumption', 'battery_capacity_kwh',
        'first_registration_date', 'has_vin', 'has_video', 'has_vr360', 'video_url', 'vr_url', 'external_id', 'ad_number',
        'published_at', 'archived_at', 'expires_at', 'free_renewal_used', 'expiry_warning_sent_at', 'quiet_mail_sent_at',
        'acquisition_source', 'acquisition_medium', 'acquisition_campaign',
    ];

    protected function casts(): array
    {
        return [
            'status' => ListingStatus::class,
            'price_negotiable' => 'boolean',
            'price_on_request' => 'boolean',
            'for_parts' => 'boolean',
            'has_vin' => 'boolean',
            'has_video' => 'boolean',
            'has_vr360' => 'boolean',
            'warranty_until' => 'date',
            'first_registration_date' => 'date',
            'published_at' => 'datetime',
            'first_published_at' => 'datetime',
            'archived_at' => 'datetime',
            'expires_at' => 'datetime',
            'free_renewal_used' => 'boolean',
            'expiry_warning_sent_at' => 'datetime',
            'quiet_mail_sent_at' => 'datetime',
            'auction_ends_at' => 'datetime',
            'auction_ending_notified_at' => 'datetime',
            'auction_closed_notified_at' => 'datetime',
            'wltp_consumption' => 'decimal:1',
            'battery_capacity_kwh' => 'decimal:1',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getRouteKey(): string
    {
        return $this->slug.'-'.$this->getKey();
    }

    public function resolveRouteBinding($value, $field = null)
    {
        if ($field === null && is_string($value) && preg_match('/-(\d+)$/', $value, $matches) === 1) {
            return $this->resolveRouteBindingQuery($this, $matches[1], 'id')->first();
        }

        return parent::resolveRouteBinding($value, $field);
    }

    protected static function booted(): void
    {
        static::saving(function (Listing $listing) {
            // A bump moves published_at forward. This one stays, so the ad is new only once.
            if ($listing->first_published_at === null && $listing->published_at !== null) {
                $listing->first_published_at = $listing->published_at;
            }

            if ($listing->brand_id && $listing->model_id) {
                $listing->loadMissing(['brand', 'model.parent']);
                $listing->title = $listing->composeDisplayTitle();
            }
        });

        static::creating(function (Listing $listing) {
            if ($listing->company_id && ! $listing->ad_number) {
                $lock = Cache::lock('listing-ad-number:'.$listing->company_id, 15);
                $lock->block(10);
                static::$numberLocks[spl_object_id($listing)] = $lock;
                $listing->ad_number = static::nextAdNumberForCompany((int) $listing->company_id);
            }

            if (empty($listing->slug)) {
                $base = Str::slug($listing->title ?: 'listing');
                $listing->slug = $base.'-'.Str::random(6);
            }
        });

        static::created(function (Listing $listing) {
            $key = spl_object_id($listing);

            if (isset(static::$numberLocks[$key])) {
                static::$numberLocks[$key]->release();
                unset(static::$numberLocks[$key]);
            }
        });
    }

    public function vehicleName(): string
    {
        $this->loadMissing(['brand', 'model.parent']);

        return implode(' ', array_filter([...$this->vehicleNameParts(), $this->car_variant]));
    }

    public function composeDisplayTitle(): string
    {
        $name = $this->vehicleName();

        if ($this->ad_name) {
            return trim($name.' '.$this->ad_name);
        }

        return $name ?: ($this->title ?? '');
    }

    public function breadcrumbModelName(): string
    {
        $this->loadMissing('model.parent');

        if ($this->model?->parent) {
            return trim($this->model->parent->name.' '.$this->model->name);
        }

        return $this->modelLabel();
    }

    public function breadcrumbAdName(): string
    {
        $name = $this->vehicleName();

        if ($this->ad_name) {
            return trim($name.' — '.$this->ad_name);
        }

        if ($name !== '') {
            return $name;
        }

        return $this->car_variant ?: ($this->title ?? '');
    }

    public function displayAdNumber(): ?string
    {
        if ($this->ad_number && $this->company_id) {
            return (string) $this->ad_number;
        }

        return null;
    }

    public function locationLabel(): ?string
    {
        if (! LocationCatalog::isBulgaria($this->country_code)) {
            return LocationCatalog::countryName($this->country_code);
        }

        if ($this->city && $this->region && mb_strtolower($this->city) !== mb_strtolower($this->region->name)) {
            return $this->city.', '.$this->region->name;
        }

        return $this->city ?: $this->region?->name;
    }

    public function mapsUrl(): ?string
    {
        $query = $this->locationLabel();

        return $query ? 'https://www.google.com/maps/search/?api=1&query='.urlencode($query) : null;
    }

    public static function nextAdNumberForCompany(int $companyId): int
    {
        $max = static::query()->where('company_id', $companyId)->max('ad_number');

        return ($max ?? 1000) + 1;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function bids(): HasMany
    {
        return $this->hasMany(ListingBid::class);
    }

    public function acceptedBid(): BelongsTo
    {
        return $this->belongsTo(ListingBid::class, 'accepted_bid_id');
    }

    public function pricingType(): string
    {
        return $this->pricing_type ?: 'fixed';
    }

    public function displayPricingType(): string
    {
        if ($this->pricing_type === 'auction' || $this->pricing_type === 'negotiable') {
            return $this->pricing_type;
        }

        if ($this->price_on_request) {
            return 'negotiable';
        }

        return 'fixed';
    }

    public function showsNegotiablePrice(): bool
    {
        return $this->displayPricingType() === 'negotiable';
    }

    public function isAuction(): bool
    {
        return $this->pricingType() === 'auction';
    }

    public function isNegotiableListing(): bool
    {
        return $this->showsNegotiablePrice() || $this->price_negotiable;
    }

    public function auctionIsOpen(): bool
    {
        return $this->isAuction()
            && $this->accepted_bid_id === null
            && $this->auction_ends_at !== null
            && $this->auction_ends_at->isFuture()
            && $this->status === ListingStatus::Published;
    }

    /** The auction is over and the car is still on sale, so the seller may start again or choose another kind of price. */
    public function auctionCanRestart(): bool
    {
        return $this->isAuction()
            && $this->status === ListingStatus::Published
            && ! $this->auctionIsOpen();
    }

    public function highestBidAmount(): int
    {
        if ($this->relationLoaded('bids')) {
            return (int) ($this->bids->max('amount') ?? 0);
        }

        return (int) ($this->bids()->max('amount') ?? 0);
    }

    public function currentPriceAmount(): int
    {
        if (! $this->isAuction()) {
            return (int) $this->price;
        }

        if ($this->accepted_bid_id) {
            $accepted = $this->acceptedBid;

            return (int) ($accepted->amount ?? $this->price);
        }

        return max((int) ($this->auction_start_price ?? 0), $this->highestBidAmount(), (int) $this->price);
    }

    /** The text that goes out with the link when someone shares the ad. */
    public function shareText(): string
    {
        $title = $this->composeDisplayTitle();

        if (! $this->auctionIsOpen()) {
            return $title;
        }

        return __('messages.share_auction', [
            'title' => $title,
            'price' => number_format($this->currentPriceAmount(), 0, '', app()->getLocale() === 'en' ? ',' : ' '),
            'date' => $this->auction_ends_at->timezone('Europe/Sofia')->format('d.m.Y H:i'),
        ]);
    }

    public function nextBidMinimum(): int
    {
        $highest = $this->highestBidAmount();

        if ($highest > 0) {
            return $highest + 1;
        }

        return max(1, (int) ($this->auction_start_price ?? $this->price));
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(VehicleBrand::class, 'brand_id');
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class, 'model_id');
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ListingImage::class)->orderBy('sort_order');
    }

    /** @return HasMany<ListingPart, $this> */
    public function parts(): HasMany
    {
        return $this->hasMany(ListingPart::class);
    }

    /**
     * As buyers see them: those with a price first, the sold ones last, otherwise in the order of the catalog.
     *
     * @return Collection<int, ListingPart>
     */
    public function sortedParts(?string $first = null): Collection
    {
        $order = array_flip(CarParts::codes());

        return $this->parts
            ->filter(fn (ListingPart $part) => isset($order[$part->part]))
            ->sortBy(fn (ListingPart $part) => [
                $part->part === $first ? 0 : 1,
                $part->isSold() ? 1 : 0,
                $part->price ? 0 : 1,
                $order[$part->part],
            ])
            ->values();
    }

    public function priceChanges(): HasMany
    {
        return $this->hasMany(ListingPriceChange::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function latestPriceChange(): HasOne
    {
        return $this->hasOne(ListingPriceChange::class)->ofMany(['created_at' => 'max', 'id' => 'max']);
    }

    /** An auction shows its bids, not a price history. */
    public function showsPriceHistory(): bool
    {
        return ! $this->isAuction() && ! $this->showsNegotiablePrice() && $this->priceChanges->isNotEmpty();
    }

    /** The change that led to the price shown now, for the arrow next to it. */
    public function shownPriceChange(): ?ListingPriceChange
    {
        if ($this->isAuction() || $this->showsNegotiablePrice()) {
            return null;
        }

        $change = $this->relationLoaded('priceChanges') ? $this->priceChanges->first() : $this->latestPriceChange;

        return $change && $change->new_price === (int) $this->price && $change->new_price !== $change->old_price
            ? $change
            : null;
    }

    /** True when the seller has ticked "Price includes VAT". No tick says nothing about VAT. */
    public function priceIncludesVat(): bool
    {
        return ! $this->showsNegotiablePrice() && $this->features->contains('slug', VehicleFeature::WITH_VAT);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ListingReport::class);
    }

    public function inquiries(): HasMany
    {
        return $this->hasMany(ListingInquiry::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(FavoriteListing::class);
    }

    public function promotions(): HasMany
    {
        return $this->hasMany(ListingPromotion::class);
    }

    public function activePromotion(): HasOne
    {
        return $this->hasOne(ListingPromotion::class)->ofMany(
            ['id' => 'max'],
            function ($query) {
                $query->where('status', ListingPromotion::ACTIVE)
                    ->where('ends_at', '>', now());
            },
        );
    }

    /** @return array{name: string, border_color: string}|null */
    public function promotionHighlight(): ?array
    {
        $promotion = $this->relationLoaded('activePromotion') ? $this->activePromotion : null;
        $color = $promotion?->safeBorderColor();

        if (! $promotion || ! $color) {
            return null;
        }

        return [
            'name' => $promotion->plan_name,
            'border_color' => $color,
        ];
    }

    public function features(): BelongsToMany
    {
        return $this->belongsToMany(VehicleFeature::class, 'listing_feature');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', ListingStatus::Published);
    }

    /** The order buyers pick in the search and on a dealer page. The id keeps equal cars in one order on every page. */
    public function scopeSortedFor(Builder $query, mixed $sort): Builder
    {
        match ($sort) {
            'price_asc' => $query->orderByPrice(),
            'price_desc' => $query->orderByPrice('desc'),
            'year_desc' => $query->orderByDesc('year')->orderByDesc('id'),
            'mileage_asc' => $query->orderByRaw('mileage IS NULL')->orderBy('mileage')->orderByDesc('id'),
            default => $query->orderByDesc('published_at')->orderByDesc('id'),
        };

        return $query;
    }

    /** The cars that everybody sees. Cars for parts are only in their own search, see partsInMarket. */
    public function scopeInMarket(Builder $query): Builder
    {
        return $query->onSale()->where('for_parts', false);
    }

    public function scopePartsInMarket(Builder $query): Builder
    {
        return $query->onSale()->where('for_parts', true);
    }

    /** The ads next to this one: whole cars for a whole car, cars for parts for a car for parts. */
    public function scopeInMarketLike(Builder $query, self $listing): Builder
    {
        return $listing->for_parts ? $query->partsInMarket() : $query->inMarket();
    }

    /** App versions from before the cars for parts would show one as a normal car. */
    public function scopeKnownToApp(Builder $query): Builder
    {
        return AppFeatures::knowsParts() ? $query : $query->where('for_parts', false);
    }

    /**
     * Published ads still inside their sale period, whole cars and cars for parts. An open listing
     * auction stays visible until its own clock ends, even if the ad period has passed.
     */
    public function scopeOnSale(Builder $query): Builder
    {
        return $query->where('status', ListingStatus::Published)
            ->where(function (Builder $visible) {
                $visible->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now())
                    ->orWhere(function (Builder $auction) {
                        $auction->where('pricing_type', 'auction')
                            ->whereNull('accepted_bid_id')
                            ->where('auction_ends_at', '>', now());
                    });
            })
            ->fromActiveSeller();
    }

    /** Leaves out the ads of suspended people and dealers. Their pages don't open. */
    public function scopeFromActiveSeller(Builder $query): Builder
    {
        return $query->whereDoesntHave('user', fn (Builder $seller) => $seller->whereNotNull('suspended_at'))
            ->whereDoesntHave('company', fn (Builder $seller) => $seller->whereNotNull('suspended_at'));
    }

    /** Ads with a price a buyer can compare. The other ads store 0 and show "negotiable" instead. */
    public function scopeWithPrice(Builder $query): Builder
    {
        return $query->where('price', '>', 0)
            ->where('price_on_request', false)
            ->where(fn (Builder $type) => $type->whereNull('pricing_type')->orWhere('pricing_type', '!=', 'negotiable'));
    }

    /** Sorts by price, and keeps the ads without a price at the end in both directions. */
    public function scopeOrderByPrice(Builder $query, string $direction = 'asc'): Builder
    {
        return $query
            ->orderByRaw("CASE WHEN price > 0 AND price_on_request = ? AND COALESCE(pricing_type, '') <> 'negotiable' THEN 0 ELSE 1 END", [false])
            ->orderBy('price', $direction)
            ->orderByDesc('published_at')
            ->orderByDesc('id');
    }

    public function sellerSuspended(): bool
    {
        $this->loadMissing(['user', 'company']);

        return $this->user?->suspended_at !== null || $this->company?->suspended_at !== null;
    }

    /**
     * End bidding and tell the bidders. The ad stays published, so a later
     * restore puts it back in search. The clock is not started again. They have
     * their notice, so the usual "ending soon" and "closed" mails are skipped.
     */
    public function stopOpenAuction(?string $reason = null): void
    {
        if (! $this->openAuction()) {
            return;
        }

        $this->tellBiddersAuctionStopped($reason);
        static::withoutTimestamps(fn () => $this->forceFill([
            'auction_ends_at' => now(),
            'auction_ending_notified_at' => $this->auction_ending_notified_at ?? now(),
            'auction_closed_notified_at' => now(),
        ])->save());
    }

    public function openAuction(): bool
    {
        return $this->pricing_type === 'auction'
            && $this->accepted_bid_id === null
            && $this->auction_ends_at !== null
            && $this->auction_ends_at->isFuture();
    }

    public function adExpired(): bool
    {
        if ($this->openAuction()) {
            return false;
        }

        return $this->expires_at !== null && $this->expires_at->lte(now());
    }

    /** Buyers can start a chat, see the phone or write to the seller only while the ad runs. */
    public function acceptsContact(): bool
    {
        return $this->status === ListingStatus::Published && ! $this->adExpired() && ! $this->sellerSuspended();
    }

    /** The chat this buyer already has about the car. It stays open after the ad expires. */
    public function chatWith(?User $buyer): ?Conversation
    {
        return $buyer
            ? Conversation::query()->where('listing_id', $this->id)->where('buyer_id', $buyer->id)->first()
            : null;
    }

    public function scopeNotArchived(Builder $query): Builder
    {
        return $query->whereNotIn('status', [ListingStatus::Archived]);
    }

    public function archive(?string $reason = null): void
    {
        $this->tellBiddersAuctionStopped($reason);

        $this->update([
            'status' => ListingStatus::Archived,
            'archived_at' => now(),
        ]);
    }

    /** Counts a view, a phone tap or a message. The ad doesn't count as edited. */
    public function countUp(string $column): void
    {
        static::withoutTimestamps(fn () => $this->increment($column));
    }

    public function publish(): void
    {
        app(ListingLifecycle::class)->publish($this);
    }

    public function markSold(?string $reason = null): void
    {
        $this->tellBiddersAuctionStopped($reason);

        $this->update([
            'status' => ListingStatus::Sold,
            'archived_at' => now(),
        ]);

        app(ListingChat::class)->closeForListing($this);
    }

    private function tellBiddersAuctionStopped(?string $reason): void
    {
        if ($this->pricing_type !== 'auction' || $this->accepted_bid_id) {
            return;
        }

        if (! $this->bids()->exists()) {
            return;
        }

        $text = trim((string) $reason);

        app(AuctionNotifier::class)->auctionCancelled(
            $this,
            $text !== '' ? $text : __('messages.auction_cancelled_default'),
        );
    }

    public function contactPhone(): ?string
    {
        if ($this->company_id) {
            return $this->company?->phone;
        }

        return $this->user?->phone;
    }

    public function sellerEmail(): ?string
    {
        if ($this->company_id) {
            return $this->company?->email ?: $this->user?->email;
        }

        return $this->user?->email;
    }

    public function isNewAd(?int $days = null): bool
    {
        if (! $this->published_at) {
            return false;
        }

        $days ??= (int) config('listings.new_ad_days', 7);

        return $this->published_at->gte(now()->subDays($days));
    }

    public function hasFixedPrice(): bool
    {
        return ! $this->price_on_request;
    }
}
