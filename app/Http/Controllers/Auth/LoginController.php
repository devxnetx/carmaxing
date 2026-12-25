<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\WelcomeMail;
use App\Models\User;
use App\Services\Attribution;
use App\Services\EmailLoginCode;
use App\Services\ProductEvents;
use App\Support\AuthenticatedAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        if ($request->boolean('add') && $request->user()) {
            AuthenticatedAccounts::beginAdd();
        }

        if ($away = $this->awayUnlessAdding($request)) {
            return $away;
        }

        $this->rememberReturnUrl($request);

        return view('auth.login');
    }

    public function store(Request $request, EmailLoginCode $codes): RedirectResponse
    {
        if ($away = $this->awayUnlessAdding($request)) {
            return $away;
        }

        $email = strtolower($request->validate([
            'email' => ['required', 'email', 'max:255'],
        ])['email']);

        try {
            $codes->send($email);
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'email' => __('messages.login_code_send_failed'),
            ]);
        }

        $request->session()->put('login.email', $email);

        return redirect()->route('login.code.show');
    }

    public function showCode(Request $request): View|RedirectResponse
    {
        if ($away = $this->awayUnlessAdding($request)) {
            return $away;
        }

        $email = $request->session()->get('login.email');

        if (! is_string($email) || $email === '') {
            return redirect()->route('login');
        }

        return view('auth.code', ['email' => $email]);
    }

    public function verifyCode(Request $request, EmailLoginCode $codes): RedirectResponse
    {
        if ($away = $this->awayUnlessAdding($request)) {
            return $away;
        }

        $email = $request->session()->get('login.email');

        if (! is_string($email) || $email === '') {
            return redirect()->route('login');
        }

        $code = preg_replace('/\D+/', '', (string) $request->input('code')) ?? '';
        $request->merge(['code' => $code]);
        $request->validate([
            'code' => ['required', 'digits:6'],
        ]);

        if (! $codes->verify($email, $code)) {
            throw ValidationException::withMessages([
                'code' => __('messages.login_code_invalid'),
            ]);
        }

        $user = $this->findOrCreate($email);

        if ($user->isSuspended()) {
            throw ValidationException::withMessages([
                'code' => __('messages.account_suspended_login'),
            ]);
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();
        AuthenticatedAccounts::sync($user);
        $request->session()->forget([AuthenticatedAccounts::ADDING_KEY, 'login.email']);

        if ($user->needsOnboarding()) {
            return redirect()->route('onboarding.show');
        }

        return redirect()->intended($this->homeFor($user));
    }

    private function awayUnlessAdding(Request $request): ?RedirectResponse
    {
        if ($request->user() && ! AuthenticatedAccounts::adding()) {
            return redirect()->to($this->homeFor($request->user()));
        }

        return null;
    }

    private function rememberReturnUrl(Request $request): void
    {
        $redirect = $request->query('redirect');

        if (! is_string($redirect) || $redirect === '') {
            return;
        }

        $sameSitePath = str_starts_with($redirect, '/') && ! str_starts_with($redirect, '//');
        $scheme = parse_url($redirect, PHP_URL_SCHEME);
        $host = parse_url($redirect, PHP_URL_HOST);
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        $sameHost = in_array($scheme, ['http', 'https'], true) && $host !== null && $host === $appHost;

        if ($sameSitePath || $sameHost) {
            $request->session()->put('url.intended', $redirect);
        }
    }

    private function findOrCreate(string $email): User
    {
        $user = User::query()->where('email', $email)->first();

        if ($user) {
            return $user;
        }

        $local = strstr($email, '@', true) ?: 'User';
        $user = User::query()->create([
            'name' => Str::headline(str_replace(['.', '_', '-'], ' ', $local)),
            'email' => $email,
            'locale' => app()->getLocale(),
            'email_verified_at' => now(),
            ...app(Attribution::class)->columns(),
        ]);
        app(ProductEvents::class)->record(ProductEvents::ACCOUNT, null, $user->id, 'web');

        try {
            Mail::to($user)->send(new WelcomeMail($user));
        } catch (\Throwable) {
        }

        return $user;
    }

    private function homeFor($user): string
    {
        if ($user->needsOnboarding()) {
            return route('onboarding.show');
        }

        return $user->isAdmin()
            ? route('admin.home')
            : route('dashboard');
    }
}
