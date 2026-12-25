<?php

namespace App\Providers;

use App\Models\Listing;
use App\Models\ListingPriceChange;
use App\Observers\ListingObserver;
use App\Observers\ListingPriceChangeObserver;
use App\Services\Ads\AdCampaignCheckoutGateway;
use App\Services\Ads\AdCampaignSelector;
use App\Services\Ads\StripeAdCampaignCheckoutGateway;
use App\Services\MarketValueService;
use App\Services\Promotions\PromotionCheckoutGateway;
use App\Services\Promotions\StripePromotionCheckoutGateway;
use App\Services\Wallet\StripeWalletCheckoutGateway;
use App\Services\Wallet\WalletCheckoutGateway;
use App\Support\CloudConfiguration;
use App\View\Composers\FooterComposer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Apple\Provider as AppleProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        CloudConfiguration::apply($this->app);

        $this->app->bind(PromotionCheckoutGateway::class, StripePromotionCheckoutGateway::class);
        $this->app->bind(AdCampaignCheckoutGateway::class, StripeAdCampaignCheckoutGateway::class);
        $this->app->bind(WalletCheckoutGateway::class, StripeWalletCheckoutGateway::class);
        $this->app->singleton(AdCampaignSelector::class);
        $this->app->scoped(MarketValueService::class);
    }

    public function boot(): void
    {
        if ($this->app->environment('local') && $devTo = config('mail.dev_to')) {
            Mail::alwaysTo($devTo);
        }

        RateLimiter::for('company-api', function (Request $request) {
            $key = $request->attributes->get('api_key')?->id ?? $request->ip();

            return Limit::perMinute(config('api.requests_per_minute', 60))->by('api:'.$key);
        });

        View::composer('components.footer', FooterComposer::class);

        Vite::useStyleTagAttributes(fn () => ['fetchpriority' => 'high']);

        Listing::observe(ListingObserver::class);
        ListingPriceChange::observe(ListingPriceChangeObserver::class);

        $this->app['events']->listen(function (SocialiteWasCalled $event) {
            $event->extendSocialite('apple', AppleProvider::class);
        });
    }
}
