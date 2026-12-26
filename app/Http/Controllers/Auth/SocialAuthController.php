<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\WelcomeMail;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\AppLoginCode;
use App\Services\Attribution;
use App\Services\ProductEvents;
use App\Services\SocialAvatarService;
use App\Support\AuthenticatedAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;

class SocialAuthController extends Controller
{
    private array $providers = ['google', 'facebook', 'apple'];

    public function __construct(
        private SocialAvatarService $avatars,
    ) {}

    public function redirect(string $provider): RedirectResponse
    {
        $this->validateProvider($provider);

        $appRedirect = $this->validatedAppRedirect(request()->query('app_redirect'));

        if (request()->filled('app_redirect') && $appRedirect === null) {
            abort(400);
        }

        $currentUser = Auth::user();

        if ($appRedirect === null && request()->boolean('add') && $currentUser instanceof User) {
            AuthenticatedAccounts::beginAdd();
        }

        if ($appRedirect === null && $currentUser instanceof User && ! AuthenticatedAccounts::adding()) {
            return $this->postLoginRedirect($currentUser);
        }

        if ($appRedirect !== null) {
            session(['app.auth_redirect' => $appRedirect]);
        } elseif ($redirect = request()->query('redirect')) {
            $appHost = parse_url(config('app.url'), PHP_URL_HOST);
            $redirectHost = parse_url($redirect, PHP_URL_HOST);

            if ($redirectHost === null || $redirectHost === $appHost) {
                session(['url.intended' => $redirect]);
            }
        }

        $driver = Socialite::driver($provider);

        if ($provider === 'google') {
            $driver->with(['prompt' => 'select_account']);
        }

        return $driver->redirect();
    }

    public function callback(string $provider, AppLoginCode $codes): RedirectResponse
    {
        $this->validateProvider($provider);

        $appRedirect = session()->pull('app.auth_redirect');

        try {
            $socialUser = Socialite::driver($provider)->user();
        } catch (\Throwable $exception) {
            if (is_string($appRedirect)) {
                return $this->redirectToApp($appRedirect, ['error' => 'google']);
            }

            // Closing the provider's window comes back here too, without a code.
            if (request()->filled('code')) {
                report($exception);
            }

            return redirect()->route('login')->withErrors([
                'email' => __('messages.social_login_failed'),
            ]);
        }

        $user = $this->findOrCreateFromSocial($provider, $socialUser);

        if ($user->isSuspended()) {
            if (is_string($appRedirect)) {
                return $this->redirectToApp($appRedirect, ['error' => 'suspended']);
            }

            return redirect()->route('login')->withErrors([
                'email' => __('messages.account_suspended_login'),
            ]);
        }

        if (is_string($appRedirect)) {
            return $this->redirectToApp($appRedirect, [
                'code' => $codes->issue($user),
            ]);
        }

        Auth::login($user, remember: true);
        request()->session()->regenerate();
        AuthenticatedAccounts::sync($user);
        request()->session()->forget(AuthenticatedAccounts::ADDING_KEY);

        return $this->postLoginRedirect($user);
    }

    public function logout(): RedirectResponse
    {
        if (AuthenticatedAccounts::logoutCurrent()) {
            return redirect()->route('dashboard');
        }

        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('home');
    }

    private function postLoginRedirect(User $user): RedirectResponse
    {
        if ($user->needsOnboarding()) {
            return redirect()->route('onboarding.show');
        }

        return redirect()->intended(route('dashboard'));
    }

    private function findOrCreateFromSocial(string $provider, SocialiteUser $socialUser): User
    {
        $account = SocialAccount::query()
            ->where('provider', $provider)
            ->where('provider_id', (string) $socialUser->getId())
            ->first();

        $remoteAvatar = $socialUser->getAvatar();

        if ($account) {
            $account->update([
                'avatar' => $remoteAvatar,
                'token' => $socialUser->token,
                'refresh_token' => $socialUser->refreshToken,
            ]);

            $this->syncUserAvatar($account->user, $remoteAvatar);

            return $account->user;
        }

        $user = User::query()->where('email', $socialUser->getEmail())->first();
        $isNewUser = false;

        if (! $user) {
            $user = User::query()->create([
                'name' => $socialUser->getName() ?? $socialUser->getNickname() ?? 'User',
                'email' => $socialUser->getEmail(),
                'locale' => app()->getLocale(),
                'email_verified_at' => now(),
                ...app(Attribution::class)->columns(),
            ]);
            app(ProductEvents::class)->record(ProductEvents::ACCOUNT, null, $user->id, 'web');
            $isNewUser = true;
        }

        $user->socialAccounts()->create([
            'provider' => $provider,
            'provider_id' => (string) $socialUser->getId(),
            'avatar' => $remoteAvatar,
            'token' => $socialUser->token,
            'refresh_token' => $socialUser->refreshToken,
        ]);

        $this->syncUserAvatar($user, $remoteAvatar);

        if ($isNewUser && $user->email) {
            try {
                Mail::to($user)->send(new WelcomeMail($user));
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return $user;
    }

    private function validatedAppRedirect(mixed $url): ?string
    {
        if (! is_string($url) || strlen($url) < 8 || strlen($url) > 500 || preg_match('/[\s\x00-\x1f]/', $url)) {
            return null;
        }

        $parts = parse_url($url);

        if (! is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');

        if (! in_array($scheme, ['exp', 'exps', 'carmaxing'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        return $url;
    }

    private function redirectToApp(string $url, array $query): RedirectResponse
    {
        $separator = str_contains($url, '?') ? '&' : '?';

        return redirect()->away($url.$separator.http_build_query($query));
    }

    private function validateProvider(string $provider): void
    {
        abort_unless(in_array($provider, $this->providers, true), 404);
    }

    private function syncUserAvatar(User $user, ?string $remoteAvatar): void
    {
        $path = $this->avatars->syncForUser($user, $remoteAvatar);

        if ($path && $path !== $user->avatar) {
            $user->update(['avatar' => $path]);
        }
    }
}
