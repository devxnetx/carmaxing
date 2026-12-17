<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\WelcomeMail;
use App\Models\User;
use App\Services\EmailLoginCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(): View|RedirectResponse
    {
        if (auth()->check()) {
            return redirect()->to($this->homeFor(auth()->user()));
        }

        return view('auth.login');
    }

    public function store(Request $request, EmailLoginCode $codes): RedirectResponse
    {
        if (auth()->check()) {
            return redirect()->to($this->homeFor(auth()->user()));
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
        if (auth()->check()) {
            return redirect()->to($this->homeFor(auth()->user()));
        }

        $email = $request->session()->get('login.email');

        if (! is_string($email) || $email === '') {
            return redirect()->route('login');
        }

        return view('auth.code', ['email' => $email]);
    }

    public function verifyCode(Request $request, EmailLoginCode $codes): RedirectResponse
    {
        if (auth()->check()) {
            return redirect()->to($this->homeFor(auth()->user()));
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
        Auth::login($user, remember: true);
        $request->session()->regenerate();
        $request->session()->forget('login.email');

        if ($user->needsOnboarding()) {
            return redirect()->route('onboarding.show');
        }

        return redirect()->intended($this->homeFor($user));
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
            'email_verified_at' => now(),
        ]);

        try {
            Mail::to($user->email)->send(new WelcomeMail($user));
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
            ? route('admin.dashboard')
            : route('dashboard');
    }
}
