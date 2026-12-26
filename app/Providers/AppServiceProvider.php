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
use App\Support\ActionRateLimits;
use App\Support\CloudConfiguration;
use App\Support\EmailText;
use App\View\Composers\FooterComposer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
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
        // The live server still has APP_ENV=local, so isProduction() is false
        // there. The guard stays on for tests only. Turning it on for every
        // non-production environment would 500 the public site on a lazy load.
        Model::preventLazyLoading($this->app->runningUnitTests());

        if ($this->app->environment('local') && $devTo = config('mail.dev_to')) {
            Mail::alwaysTo($devTo);
        }

        // Every designed email also carries its text without the design.
        Event::listen(function (MessageSending $event) {
            $html = $event->message->getHtmlBody();

            if (is_string($html) && $event->message->getTextBody() === null) {
                $event->message->text(EmailText::from($html));
            }
        });

        RateLimiter::for('company-api', function (Request $request) {
            $key = $request->attributes->get('api_key')?->id ?? $request->ip();

            return Limit::perMinute(config('api.requests_per_minute', 60))->by('api:'.$key);
        });

        $this->limitActions('seller-conversations', 'conversations_per_hour', 'hour');
        $this->limitActions('chat-replies', 'messages_per_minute', 'minute');
        $this->limitActions('listing-contacts', 'contacts_per_hour', 'hour');
        $this->limitActions('listing-reports', 'reports_per_hour', 'hour');
        $this->limitActions('listing-bids', 'bids_per_hour', 'hour');
        $this->limitActions('listing-favorites', 'favorites_per_minute', 'minute');
        RateLimiter::for('app', fn (Request $request) => ActionRateLimits::app($request, 'app'));
        RateLimiter::for('app-auction', fn (Request $request) => ActionRateLimits::app($request, 'app_auction'));
        RateLimiter::for('phone-taps', fn (Request $request) => ActionRateLimits::phoneTaps($request));

        View::composer('components.footer', FooterComposer::class);

        Vite::useStyleTagAttributes(fn () => ['fetchpriority' => 'high']);

        Sanctum::authenticateAccessTokensUsing(function ($accessToken, bool $isValid) {
            if (! $isValid || ! $accessToken) {
                return $isValid;
            }

            $used = $accessToken->last_used_at ?? $accessToken->created_at;
            $days = (int) config('sanctum.idle_days', 180);

            if ($days > 0 && $used && $used->lt(now()->subDays($days))) {
                $accessToken->delete();

                return false;
            }

            return true;
        });

        Listing::observe(ListingObserver::class);
        ListingPriceChange::observe(ListingPriceChangeObserver::class);

        $this->app['events']->listen(function (SocialiteWasCalled $event) {
            $event->extendSocialite('apple', AppleProvider::class);
        });
    }

    private function limitActions(string $name, string $configKey, string $period): void
    {
        RateLimiter::for($name, function (Request $request) use ($configKey, $period) {
            return ActionRateLimits::perUserAndIp($request, (int) config('rate_limits.'.$configKey), $period);
        });
    }
}
