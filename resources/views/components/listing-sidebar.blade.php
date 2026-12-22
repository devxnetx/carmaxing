@props(['listing', 'isFavorited' => false, 'latestPriceChange' => null, 'marketEstimate' => null, 'auctionBids' => null])

@php
    $shareUrl = route('listings.show', $listing);
    $shareText = $listing->composeDisplayTitle();
    $banks = collect(config('leasing.banks'))->map(fn ($b) => [
        'slug' => $b['slug'],
        'name' => $b['name'],
        'annual_rate' => $b['annual_rate'],
        'min_down_payment' => $b['min_down_payment'],
        'max_months' => $b['max_months'],
    ])->values();
    $isOwner = \App\Support\ActingProfile::managesListing(auth()->user(), $listing);
    $auctionBids = collect($auctionBids ?? []);
    $shownPrice = $listing->isAuction() ? $listing->currentPriceAmount() : (int) $listing->price;
    $showLeasing = $listing->hasFixedPrice() && ! $listing->isAuction();
    $auctionInterval = $listing->isAuction()
        ? \App\Support\AppApi\ListingPayload::auctionPollIntervalFor($listing)
        : null;
    $offerSignature = $auctionBids
        ->map(fn ($bid) => $bid->id.':'.$bid->amount.':'.((int) $listing->accepted_bid_id === (int) $bid->id ? '1' : '0'))
        ->implode('|');
@endphp

<div
    {{ $attributes->class('space-y-4 lg:sticky lg:top-20 lg:self-start') }}
    @if($listing->isAuction())
        data-auction-live
        data-auction-url="{{ route('listings.auction-state', $listing) }}"
        data-auction-interval="{{ $auctionInterval }}"
    @endif
>
    @if($listing->isAuction() && $isOwner)
        <div class="card p-6">
            <div class="flex items-start justify-between gap-3">
                <h2 class="text-sm font-semibold">{{ __('messages.auction_bids') }}</h2>
                <x-auction-countdown :listing="$listing" size="plain" />
            </div>
            <div data-auction-offers data-signature="{{ $offerSignature }}" data-empty="{{ __('messages.auction_no_bids') }}">
            @forelse($auctionBids as $bid)
                <div class="mt-3 flex items-center justify-between gap-3 border-t border-[var(--color-border)] pt-3" data-offer-id="{{ $bid->id }}">
                    <div class="flex min-w-0 items-center gap-3">
                        @if($bid->user?->avatarUrl())
                            <img src="{{ $bid->user->avatarUrl() }}" alt="" class="h-9 w-9 rounded-full" style="object-fit:cover">
                        @else
                            <span class="flex h-9 w-9 items-center justify-center rounded-full bg-brand-600 text-sm font-bold text-white">{{ mb_strtoupper(mb_substr($bid->user?->name ?: '?', 0, 1)) }}</span>
                        @endif
                        <div class="min-w-0">
                            <div class="flex min-w-0 items-center gap-2">
                                <span class="truncate text-sm font-medium">{{ $bid->user?->name }}</span>
                                @if($bid->created_at)
                                    <span class="shrink-0 text-xs text-[var(--color-text-muted)]" data-offer-ago="{{ $bid->id }}">{{ $bid->created_at->locale(app()->getLocale())->diffForHumans() }}</span>
                                @endif
                            </div>
                            <div class="text-xs text-[var(--color-text-muted)]">{{ $bid->user?->phone }}</div>
                        </div>
                    </div>
                    <div class="shrink-0 text-right">
                        <div class="text-sm font-semibold">{{ number_format($bid->amount) }} {{ __('messages.eur') }}</div>
                        @if((int) $listing->accepted_bid_id === (int) $bid->id)
                            <div class="mt-1 text-xs font-medium text-brand-600">{{ __('messages.auction_accepted') }}</div>
                        @else
                            <form method="POST" action="{{ route('listings.bids.accept', [$listing, $bid]) }}">
                                @csrf
                                <button type="submit" class="btn-secondary auction-accept mt-1">
                                    <x-icon name="check" class="h-3.5 w-3.5" />
                                    {{ __('messages.bid_accept') }}
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <p class="mt-2 text-sm text-[var(--color-text-muted)]">{{ __('messages.auction_no_bids') }}</p>
            @endforelse
            </div>
            <template id="auction-offer-template">
                <div class="mt-3 flex items-center justify-between gap-3 border-t border-[var(--color-border)] pt-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <img data-avatar alt="" class="h-9 w-9 rounded-full" style="object-fit:cover" hidden>
                        <span data-initial class="flex h-9 w-9 items-center justify-center rounded-full bg-brand-600 text-sm font-bold text-white"></span>
                        <div class="min-w-0">
                            <div class="flex min-w-0 items-center gap-2">
                                <span data-name class="truncate text-sm font-medium"></span>
                                <span data-offer-ago class="shrink-0 text-xs text-[var(--color-text-muted)]"></span>
                            </div>
                            <div data-phone class="text-xs text-[var(--color-text-muted)]"></div>
                        </div>
                    </div>
                    <div class="shrink-0 text-right">
                        <div data-amount class="text-sm font-semibold"></div>
                        <div data-accepted class="mt-1 text-xs font-medium text-brand-600">{{ __('messages.auction_accepted') }}</div>
                        <form data-accept method="POST">
                            @csrf
                            <button type="submit" class="btn-secondary auction-accept mt-1">
                                <x-icon name="check" class="h-3.5 w-3.5" />
                                {{ __('messages.bid_accept') }}
                            </button>
                        </form>
                    </div>
                </div>
            </template>
        </div>
    @endif
    <div class="card p-6">
        <h1 class="text-xl font-bold leading-tight">
            {{ $listing->vehicleName() }}
        </h1>
        @if($listing->ad_name)
            <p class="mt-1 text-base text-[var(--color-text-muted)]">{{ $listing->ad_name }}</p>
        @endif
        @if($listing->locationLabel())
            <p class="mt-2 text-sm text-[var(--color-text-muted)]">
                <x-icon name="map-pin" class="mr-1 inline h-4 w-4" />{{ $listing->locationLabel() }}
            </p>
        @endif

        <div class="mt-4" @if($listing->hasFixedPrice()) x-data="{ priceHistoryOpen: false{{ $showLeasing ? ', leasingOpen: false' : '' }} }" @endif>
            @unless($isOwner)
                <x-auction-countdown :listing="$listing" size="view" />
            @endunless
            @if($listing->showsNegotiablePrice())
                <div class="text-2xl font-bold text-brand-600">{{ __('messages.pricing_negotiable') }}</div>
            @else
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <div class="text-3xl font-bold text-brand-600" @if($listing->isAuction()) data-auction-price @endif>
                                {{ number_format($shownPrice) }} {{ __('messages.eur') }}
                            </div>
                            @if($listing->priceChanges->isNotEmpty())
                                <button
                                    type="button"
                                    @click="priceHistoryOpen = true"
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-[var(--color-border)] text-[var(--color-text-muted)] transition hover:border-brand-500 hover:bg-[var(--color-surface-3)] hover:text-brand-600"
                                    title="{{ __('messages.price_history_title') }}"
                                    aria-label="{{ __('messages.price_history_title') }}"
                                >
                                    <x-icon name="arrows-up-down" class="h-4 w-4" />
                                </button>
                            @endif
                        </div>
                        <div class="text-sm text-[var(--color-text-muted)]" @if($listing->isAuction()) data-auction-bgn @endif>{{ number_format($listing->priceInBgn()) }} {{ __('messages.bgn') }}</div>
                    </div>
                    @if($showLeasing)
                        <button
                            type="button"
                            @click="leasingOpen = true"
                            class="btn-secondary shrink-0 text-sm text-brand-600"
                        >
                            <x-icon name="calculator" class="h-4 w-4" />
                            {{ __('messages.leasing') }}
                        </button>
                    @endif
                </div>
            @endif
            @if($listing->price_negotiable && $listing->hasFixedPrice() && ! $listing->isAuction() && ! $listing->showsNegotiablePrice())
                <span class="badge mt-2 bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-200">{{ __('messages.negotiable') }}</span>
            @endif
            @if($listing->isAuction())
                <p class="mt-2 text-sm font-medium text-brand-600" data-auction-accepted @unless($listing->accepted_bid_id) hidden @endunless>{{ __('messages.auction_accepted') }}</p>
                @if(! $isOwner && $listing->auctionIsOpen())
                    <form method="POST" action="{{ route('listings.bids.store', $listing) }}" class="mt-4" data-auction-bid>
                        @csrf
                        @guest
                            <div class="auction-bid-row">
                                <input class="input" disabled placeholder="{{ __('messages.login_to_bid') }}">
                                <button type="button" class="btn-primary" disabled>{{ __('messages.bid_submit') }}</button>
                            </div>
                            <a href="{{ route('login') }}" class="mt-2 inline-block text-sm text-brand-600">{{ __('messages.login_to_bid') }}</a>
                        @else
                            <label class="label" for="bid-amount">{{ __('messages.bid_amount') }}</label>
                            <div class="auction-bid-row">
                                <input id="bid-amount" type="number" name="amount" min="{{ $listing->nextBidMinimum() }}" class="input" required placeholder="{{ number_format($listing->nextBidMinimum()) }}" data-auction-amount>
                                <button type="submit" class="btn-primary">{{ __('messages.bid_submit') }}</button>
                            </div>
                            @error('amount')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                        @endguest
                    </form>
                @endif
            @endif
            @if($listing->hasFixedPrice() && $listing->priceChanges->isNotEmpty())
                <x-listing-price-history-modal :listing="$listing" />
            @endif
            @if($showLeasing)
                <div
                    x-show="leasingOpen"
                    x-cloak
                    @keydown.escape.window="leasingOpen = false"
                    class="fixed inset-0 z-[60] flex items-center justify-center p-4"
                    role="dialog"
                    aria-modal="true"
                    aria-label="{{ __('messages.leasing_calculator') }}"
                >
                    <div class="absolute inset-0 bg-black/50" @click="leasingOpen = false"></div>
                    <div
                        class="relative w-full max-w-md rounded-2xl border border-[var(--color-border)] bg-[var(--color-surface)] p-6 shadow-2xl"
                        style="max-height:90vh;overflow:auto"
                    >
                        <button
                            type="button"
                            @click="leasingOpen = false"
                            class="absolute right-4 top-4 rounded-lg p-1 text-[var(--color-text-muted)] transition hover:bg-[var(--color-surface-3)] hover:text-[var(--color-text)]"
                            aria-label="{{ __('messages.close') }}"
                        >
                            <x-icon name="x" class="h-5 w-5" />
                        </button>
                        <h2 class="pr-8 text-lg font-semibold">{{ __('messages.leasing_calculator') }}</h2>
                        <p class="mt-1 text-xs text-[var(--color-text-muted)]">{{ __('messages.leasing_disclaimer') }}</p>
                        <div class="mt-4 space-y-3" x-data="leasingCalculator(@js($shownPrice), @js($banks), @js(config('leasing')))">
                            <div>
                                <label class="label">{{ __('messages.leasing_bank') }}</label>
                                <select x-model="bankSlug" @change="syncBank()" class="input">
                                    <template x-for="bank in banks" :key="bank.slug">
                                        <option :value="bank.slug" x-text="bank.name"></option>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <label class="label">{{ __('messages.leasing_down_payment') }} (<span x-text="downPaymentPercent"></span>%)</label>
                                <input type="range" min="0" max="50" step="5" x-model.number="downPaymentPercent" class="w-full">
                                <p class="mt-1 text-xs text-[var(--color-text-muted)]">
                                    <span x-text="formatMoney(downPaymentAmount)"></span> {{ __('messages.eur') }}
                                </p>
                            </div>
                            <div>
                                <label class="label">{{ __('messages.leasing_term') }} (<span x-text="months"></span> {{ __('messages.leasing_months') }})</label>
                                <input type="range" :min="12" :max="maxMonths" step="6" x-model.number="months" class="w-full">
                            </div>
                        <div class="mt-5 rounded-lg bg-[var(--color-surface-3)] p-4">
                            <div class="text-xs text-[var(--color-text-muted)]">{{ __('messages.leasing_monthly') }}</div>
                            <div class="text-2xl font-bold text-brand-600">
                                <span x-text="formatMoney(monthlyPayment)"></span> {{ __('messages.eur') }}
                            </div>
                            <div class="mt-1 text-xs text-[var(--color-text-muted)]">
                                ≈ <span x-text="formatMoney(monthlyPaymentBgn)"></span> {{ __('messages.bgn') }} / {{ __('messages.leasing_months') }}
                            </div>
                            <div class="mt-3 grid grid-cols-2 gap-2 text-xs text-[var(--color-text-muted)]">
                                <div>{{ __('messages.leasing_total') }}: <strong class="text-[var(--color-text)]" x-text="formatMoney(totalPaid)"></strong> €</div>
                                <div>{{ __('messages.leasing_interest') }}: <strong class="text-[var(--color-text)]" x-text="formatMoney(totalInterest)"></strong> €</div>
                            </div>
                            <p class="mt-2 text-[10px] text-[var(--color-text-muted)]">
                                {{ __('messages.leasing_rate_note') }} <span x-text="selectedBank?.annual_rate"></span>%
                            </p>
                        </div>
                        </div>
                    </div>
                </div>
            @endif
            @isset($marketEstimate)
                @if($marketEstimate['delta'] > 0)
                    <p class="mt-2 rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800 dark:bg-green-950 dark:text-green-200">
                        {{ __('messages.market_value_below', ['amount' => number_format($marketEstimate['delta'])]) }}
                    </p>
                @elseif($marketEstimate['delta'] < 0)
                    <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200">
                        {{ __('messages.market_value_above', ['amount' => number_format(abs($marketEstimate['delta']))]) }}
                    </p>
                @else
                    <p class="mt-2 text-sm text-[var(--color-text-muted)]">{{ __('messages.market_value_fair') }}</p>
                @endif
            @endisset
        </div>

        <div class="mt-5 flex flex-wrap items-center justify-between gap-2" x-data="listingActions(@js($shareUrl), @js($shareText))">
            <div class="flex flex-wrap gap-2">
                <div x-data="compareButton('{{ $listing->slug }}', '{{ route('compare.add', $listing) }}')">
                    <button type="button" @click="add()" class="btn-secondary text-xs" :disabled="loading">
                        <x-icon name="compare" class="h-4 w-4" /> {{ __('messages.compare_add') }}
                    </button>
                </div>
                <div x-data="favoriteButton('{{ route('listings.favorite', $listing) }}', {{ $isFavorited ? 'true' : 'false' }}, {{ auth()->check() ? 'true' : 'false' }}, '{{ route('login') }}')">
                    <button type="button" @click="toggle()" class="btn-secondary text-xs" :class="favorited ? 'text-red-500' : ''">
                        <x-icon name="heart" variant="solid" class="h-4 w-4" x-show="favorited" x-cloak />
                        <x-icon name="heart" class="h-4 w-4" x-show="!favorited" />
                        <span x-text="favorited ? '{{ __('messages.saved') }}' : '{{ __('messages.save_ad') }}'"></span>
                    </button>
                </div>
                <button type="button" onclick="window.print()" class="btn-secondary text-xs">
                    <x-icon name="print" class="h-4 w-4" /> {{ __('messages.print') }}
                </button>
            </div>

            <div class="flex flex-wrap gap-2">
                <div class="relative">
                    <button type="button" @click="reportOpen = false; shareOpen = !shareOpen" class="btn-secondary text-xs">
                        <x-icon name="share" class="h-4 w-4" /> {{ __('messages.share') }}
                    </button>
                    <div x-show="shareOpen" x-cloak @click.outside="shareOpen = false" class="absolute right-0 z-10 mt-2 w-48 rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] p-2 shadow-lg">
                        <button type="button" @click="copyLink()" class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-left text-xs hover:bg-[var(--color-surface-3)]">
                            <x-icon name="link" class="h-4 w-4" /> {{ __('messages.copy_link') }}
                        </button>
                        <a :href="facebookUrl" target="_blank" rel="noopener" class="flex items-center gap-2 rounded-md px-3 py-2 text-xs hover:bg-[var(--color-surface-3)]">
                            <x-icon name="facebook" class="h-4 w-4" /> Facebook
                        </a>
                        <a :href="whatsappUrl" target="_blank" rel="noopener" class="flex items-center gap-2 rounded-md px-3 py-2 text-xs hover:bg-[var(--color-surface-3)]">
                            <x-icon name="whatsapp" class="h-4 w-4" /> WhatsApp
                        </a>
                        <a :href="viberUrl" target="_blank" rel="noopener" class="flex items-center gap-2 rounded-md px-3 py-2 text-xs hover:bg-[var(--color-surface-3)]">
                            <x-icon name="viber" class="h-4 w-4" /> Viber
                        </a>
                    </div>
                </div>
                <div class="relative">
                    <button type="button" @click="shareOpen = false; reportOpen = !reportOpen" class="btn-secondary text-xs">
                        <x-icon name="flag" class="h-4 w-4" /> {{ __('messages.report_problem') }}
                    </button>
                    <div x-show="reportOpen" x-cloak @click.outside="reportOpen = false" class="absolute right-0 z-10 mt-2 w-72 rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] p-4 shadow-lg">
                        <form method="POST" action="{{ route('listings.report', $listing) }}" class="space-y-3">
                            @csrf
                            <div>
                                <label class="label">{{ __('messages.report_reason') }}</label>
                                <select name="reason" class="input" required>
                                    <option value="scam">{{ __('messages.report_scam') }}</option>
                                    <option value="wrong_info">{{ __('messages.report_wrong_info') }}</option>
                                    <option value="duplicate">{{ __('messages.report_duplicate') }}</option>
                                    <option value="other">{{ __('messages.report_other') }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="label">{{ __('messages.report_details') }}</label>
                                <textarea name="details" rows="3" class="input" placeholder="{{ __('messages.report_details_placeholder') }}"></textarea>
                            </div>
                            <button type="submit" class="btn-secondary w-full text-xs">{{ __('messages.report_submit') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-6 space-y-2 border-t border-[var(--color-border)] pt-6 text-sm text-[var(--color-text-muted)]">
            @if($listing->displayAdNumber())
                <div class="flex justify-between gap-4">
                    <span>{{ __('messages.ad_number') }}</span>
                    <strong class="text-[var(--color-text)]">#{{ $listing->displayAdNumber() }}</strong>
                </div>
            @endif
            <div class="flex justify-between gap-4">
                <span>{{ __('messages.views') }}</span>
                <strong class="text-[var(--color-text)]">{{ number_format($listing->views_count) }}</strong>
            </div>
            <div class="flex justify-between gap-4">
                <span>{{ __('messages.last_updated') }}</span>
                <strong class="text-[var(--color-text)]">{{ $listing->updated_at->format('d.m.Y H:i') }}</strong>
            </div>
            @if($listing->published_at)
                <div class="flex justify-between gap-4">
                    <span>{{ __('messages.published_at') }}</span>
                    <strong class="text-[var(--color-text)]">{{ $listing->published_at->format('d.m.Y') }}</strong>
                </div>
            @endif
        </div>

        @auth
            @if($isOwner)
                <div class="mt-4 flex gap-2">
                    @if($listing->status->isInactive())
                        <form method="POST" action="{{ route('listings.unarchive', $listing) }}" class="flex-1">
                            @csrf
                            <button type="submit" class="btn-secondary w-full text-brand-600">{{ __('messages.unarchive') }}</button>
                        </form>
                    @else
                        <a href="{{ route('listings.edit', $listing) }}" class="btn-secondary flex-1">{{ __('messages.edit') }}</a>
                        <form method="POST" action="{{ route('listings.archive', $listing) }}" class="flex-1">
                            @csrf
                            <button type="submit" class="btn-secondary w-full text-red-600">{{ __('messages.archive') }}</button>
                        </form>
                    @endif
                </div>
                @unless($listing->status->isInactive())
                    <form method="POST" action="{{ route('listings.sold', $listing) }}" class="mt-2">
                        @csrf
                        <button type="submit" class="btn-secondary w-full">{{ __('messages.mark_sold') }}</button>
                    </form>
                @endunless
            @endif
        @endauth
    </div>

    <x-listing-seller-info :listing="$listing" />

    <x-ad-banner :spot="\App\Support\AdSpot::ListingSidebar" desktop-only />
</div>
@if($listing->isAuction())
    @once
        <script>
            (function () {
                var root = document.querySelector('[data-auction-live]');
                if (!root) {
                    return;
                }
                var url = root.getAttribute('data-auction-url');
                var timer = null;
                var stopped = false;
                var announced = false;
                var sawOpen = root.getAttribute('data-auction-interval') !== '0';

                function showAuctionToast(tone, text) {
                    if (!text) {
                        return;
                    }
                    var stack = document.querySelector('.flash-toasts');
                    if (!stack) {
                        stack = document.createElement('div');
                        stack.className = 'flash-toasts no-print';
                        stack.setAttribute('aria-live', 'polite');
                        stack.style.cssText = 'position:fixed;top:1rem;left:1rem;right:1rem;z-index:80;display:flex;flex-direction:column;align-items:center;gap:0.5rem;pointer-events:none;';
                        document.body.appendChild(stack);
                    }
                    var box = document.createElement('div');
                    box.style.cssText = 'pointer-events:auto;width:100%;max-width:28rem;';
                    var inner = document.createElement('div');
                    inner.className = 'rounded-lg border px-4 py-3 text-sm';
                    inner.setAttribute('role', 'status');
                    var dark = document.documentElement.classList.contains('dark');
                    if (tone === 'win') {
                        inner.style.cssText = dark
                            ? 'border-color:#166534;background:#052e16;color:#bbf7d0;'
                            : 'border-color:#bbf7d0;background:#f0fdf4;color:#166534;';
                    } else {
                        inner.style.cssText = dark
                            ? 'border-color:#92400e;background:#451a03;color:#fde68a;'
                            : 'border-color:#fde68a;background:#fffbeb;color:#92400e;';
                    }
                    inner.textContent = text;
                    box.appendChild(inner);
                    stack.appendChild(box);
                    setTimeout(function () {
                        box.remove();
                    }, 6000);
                }

                function announce(data) {
                    var open = !!(data.auction && data.auction.open);
                    if (open) {
                        sawOpen = true;
                    }
                    if (announced || open || !sawOpen || !data.notice || !data.notice.text) {
                        return;
                    }
                    announced = true;
                    showAuctionToast(data.notice.tone, data.notice.text);
                }

                function wait(ms) {
                    if (stopped || !ms) {
                        return;
                    }
                    timer = setTimeout(tick, ms);
                }

                function renderOffer(offer) {
                    var template = document.getElementById('auction-offer-template');
                    if (!template) {
                        return null;
                    }
                    var node = template.content.firstElementChild.cloneNode(true);
                    node.setAttribute('data-offer-id', String(offer.id));
                    var initial = node.querySelector('[data-initial]');
                    var avatar = node.querySelector('[data-avatar]');
                    var name = offer.user && offer.user.name ? offer.user.name : '';
                    if (offer.user && offer.user.avatar_url) {
                        avatar.src = offer.user.avatar_url;
                        avatar.hidden = false;
                        initial.remove();
                    } else {
                        avatar.remove();
                        initial.textContent = (name || '?').trim().charAt(0).toLocaleUpperCase();
                    }
                    node.querySelector('[data-name]').textContent = name;
                    var ago = node.querySelector('[data-offer-ago]');
                    ago.setAttribute('data-offer-ago', String(offer.id));
                    ago.textContent = offer.ago || '';
                    node.querySelector('[data-phone]').textContent = offer.user && offer.user.phone ? offer.user.phone : '';
                    node.querySelector('[data-amount]').textContent = offer.amount_label || '';
                    if (offer.accepted) {
                        node.querySelector('[data-accept]').remove();
                    } else {
                        node.querySelector('[data-accepted]').remove();
                        node.querySelector('[data-accept]').action = offer.accept_url;
                    }
                    return node;
                }

                function applyOffers(offers) {
                    var box = document.querySelector('[data-auction-offers]');
                    if (!box || !Array.isArray(offers)) {
                        return;
                    }
                    var signature = offers.map(function (offer) {
                        return offer.id + ':' + offer.amount + ':' + (offer.accepted ? '1' : '0');
                    }).join('|');
                    if (box.getAttribute('data-signature') === signature) {
                        offers.forEach(function (offer) {
                            var ago = box.querySelector('[data-offer-ago="' + offer.id + '"]');
                            if (ago) {
                                ago.textContent = offer.ago || '';
                            }
                        });
                        return;
                    }
                    box.setAttribute('data-signature', signature);
                    box.replaceChildren();
                    if (!offers.length) {
                        var empty = document.createElement('p');
                        empty.className = 'mt-2 text-sm text-[var(--color-text-muted)]';
                        empty.textContent = box.getAttribute('data-empty') || '';
                        box.append(empty);
                        return;
                    }
                    offers.forEach(function (offer) {
                        var row = renderOffer(offer);
                        if (row) {
                            box.append(row);
                        }
                    });
                }

                function apply(data) {
                    var price = document.querySelector('[data-auction-price]');
                    var bgn = document.querySelector('[data-auction-bgn]');
                    if (price && data.price_label) {
                        price.textContent = data.price_label;
                    }
                    if (bgn && data.price_bgn_label) {
                        bgn.textContent = data.price_bgn_label;
                    }
                    var accepted = document.querySelector('[data-auction-accepted]');
                    if (accepted && data.auction) {
                        accepted.hidden = !data.auction.accepted;
                    }
                    var form = document.querySelector('[data-auction-bid]');
                    if (form && data.auction) {
                        form.hidden = !data.auction.open;
                    }
                    var input = document.querySelector('[data-auction-amount]');
                    if (input && data.auction) {
                        input.min = String(data.auction.minimum_bid);
                        try {
                            input.placeholder = new Intl.NumberFormat(document.documentElement.lang || undefined).format(data.auction.minimum_bid);
                        } catch (error) {
                            input.placeholder = String(data.auction.minimum_bid);
                        }
                    }
                    applyOffers(data.bids);
                    if (data.auction && data.auction.ends_at) {
                        document.querySelectorAll('[data-auction-clock]').forEach(function (clock) {
                            clock.dispatchEvent(new CustomEvent('auction-ends', { detail: data.auction.ends_at }));
                        });
                    }
                    announce(data);
                }

                async function tick() {
                    if (stopped) {
                        return;
                    }
                    if (document.hidden) {
                        wait(5000);
                        return;
                    }
                    try {
                        var response = await fetch(url, {
                            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                        });
                        if (!response.ok) {
                            wait(15000);
                            return;
                        }
                        var data = await response.json();
                        apply(data);
                        wait(Number(data.poll_interval_ms) || 0);
                    } catch (error) {
                        wait(15000);
                    }
                }

                document.addEventListener('visibilitychange', function () {
                    if (!document.hidden && !stopped) {
                        clearTimeout(timer);
                        tick();
                    }
                });

                wait(Number(root.getAttribute('data-auction-interval')) || 15000);
            })();
        </script>
    @endonce
@endif
