<?php

use App\Http\Middleware\AuthenticateBidCarsImportApiKey;
use App\Http\Middleware\AuthenticateCompanyApiKey;
use App\Http\Middleware\CaptureAttribution;
use App\Http\Middleware\EnsureOnboardingComplete;
use App\Http\Middleware\EnsureTendersEnabled;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\RedirectPendingStaffInvite;
use App\Http\Middleware\RejectSuspendedAccount;
use App\Http\Middleware\RememberAuthenticatedAccounts;
use App\Http\Middleware\SetLocale;
use App\Support\RequestLocale;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('api/*')) {
                return null;
            }

            return '/login';
        });

        $middleware->redirectUsersTo(function () {
            $user = auth()->user();

            return $user && $user->needsOnboarding()
                ? route('onboarding.show', absolute: false)
                : route('dashboard', absolute: false);
        });

        $middleware->encryptCookies(except: [
            'theme',
        ]);

        // Gmail and other mail programs press the unsubscribe button for the person. The link itself is signed.
        $middleware->validateCsrfTokens(except: ['emails/stop/*']);

        // Apache proxies to Octane on this machine. Trust only that hop so
        // generated URLs stay on https://carmax.george-devs.space.
        $middleware->trustProxies(at: '127.0.0.1');

        $middleware->web(append: [
            SetLocale::class,
            CaptureAttribution::class,
            RememberAuthenticatedAccounts::class,
            RedirectPendingStaffInvite::class,
            RejectSuspendedAccount::class,
        ]);

        $middleware->alias([
            'onboarding' => EnsureOnboardingComplete::class,
            'admin' => EnsureUserIsAdmin::class,
            'suspended' => RejectSuspendedAccount::class,
            'company.api' => AuthenticateCompanyApiKey::class,
            'bid-cars.import' => AuthenticateBidCarsImportApiKey::class,
            'tenders.enabled' => EnsureTendersEnabled::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('searches:notify')->hourly()->withoutOverlapping();

        $schedule->command('digests:price-changes')->dailyAt('08:00')->timezone('Europe/Sofia');
        $schedule->command('digests:new-listings')->dailyAt('08:05')->timezone('Europe/Sofia');

        $schedule->command('tenders:close-expired')->everyMinute();
        $schedule->command('auctions:notify')->everyMinute();

        $schedule->command('imports:reset-stale')->everyFifteenMinutes();
        $schedule->command('us-auctions:prune')->dailyAt('04:10');
        $schedule->command('us-auctions:check-import')->hourly();

        $schedule->command('accounting:send-monthly')->monthlyOn(1, '08:00')->timezone('Europe/Sofia');
        $schedule->command('wallet:check-stripe')->hourlyAt(25)->withoutOverlapping();
        $schedule->command('wallet:close-expired-proformas')->dailyAt('00:20')->timezone('Europe/Sofia');
        $schedule->command('listings:warn-expiry')->dailyAt('08:10')->timezone('Europe/Sofia');
        $schedule->command('listings:warn-quiet')->dailyAt('08:20')->timezone('Europe/Sofia');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'message' => __('errors.body_429'),
            ], 429, $e->getHeaders());
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*') || config('app.debug')) {
                return null;
            }

            try {
                RequestLocale::apply($request, ensureSession: true);
            } catch (Throwable) {
                app()->setLocale(config('app.locale', 'bg'));
            }

            return null;
        });
    })->create();
