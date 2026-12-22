<?php

namespace App\Support;

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Throwable;

class RequestLocale
{
    public static function apply(?Request $request = null, bool $ensureSession = false): string
    {
        $request ??= request();

        if (! $request) {
            app()->setLocale(config('app.locale', 'bg'));

            return app()->getLocale();
        }

        if ($ensureSession) {
            self::ensureSession($request);
        }

        $consent = CookieConsent::fromRequest($request);

        $locale = $request->user()?->locale
            ?? ($request->hasSession() ? $request->session()->get('locale') : null)
            ?? ($consent->allowsFunctional() ? $request->cookie('locale') : null)
            ?? $request->getPreferredLanguage(['bg', 'en'])
            ?? config('app.locale', 'bg');

        if (! in_array($locale, ['bg', 'en'], true)) {
            $locale = 'bg';
        }

        app()->setLocale($locale);

        return $locale;
    }

    /**
     * A missing route never reaches the web middleware, so the session and
     * the encrypted locale cookie are still unread. Start them before the
     * error page picks a language.
     */
    private static function ensureSession(Request $request): void
    {
        if ($request->hasSession() && $request->session()->isStarted()) {
            return;
        }

        try {
            app(EncryptCookies::class)->handle(
                $request,
                fn (Request $request) => app(StartSession::class)->handle(
                    $request,
                    fn () => response(''),
                ),
            );
        } catch (Throwable) {
            // The error page still renders when the session cannot start.
        }
    }
}
