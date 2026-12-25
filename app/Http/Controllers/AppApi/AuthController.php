<?php

namespace App\Http\Controllers\AppApi;

use App\Http\Controllers\Controller;
use App\Mail\WelcomeMail;
use App\Models\User;
use App\Services\AppLoginCode;
use App\Services\Attribution;
use App\Services\EmailLoginCode;
use App\Services\OnboardingService;
use App\Services\ProductEvents;
use App\Support\AppApi\ListingPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', $credentials['email'])->first();

        if (! $user || ! is_string($user->password) || $user->password === '' || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => __('messages.login_failed'),
            ]);
        }

        if ($user->isSuspended()) {
            throw ValidationException::withMessages([
                'email' => __('messages.account_suspended_login'),
            ]);
        }

        $token = $user->createToken('app')->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => ListingPayload::user($user),
        ]);
    }

    public function sendEmailCode(Request $request, EmailLoginCode $codes): JsonResponse
    {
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

        return response()->json(['message' => 'sent']);
    }

    public function emailCode(Request $request, EmailLoginCode $codes): JsonResponse
    {
        $email = strtolower((string) $request->input('email'));
        $code = preg_replace('/\D+/', '', (string) $request->input('code')) ?? '';
        $request->merge(['email' => $email, 'code' => $code]);

        $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'code' => ['required', 'digits:6'],
        ]);

        if (! $codes->verify($email, $code)) {
            throw ValidationException::withMessages([
                'code' => __('messages.login_code_invalid'),
            ]);
        }

        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $local = strstr($email, '@', true) ?: 'User';
            $user = User::query()->create([
                'name' => Str::headline(str_replace(['.', '_', '-'], ' ', $local)),
                'email' => $email,
                'locale' => app()->getLocale(),
                'email_verified_at' => now(),
                ...app(Attribution::class)->columns($request),
            ]);
            app(ProductEvents::class)->record(ProductEvents::ACCOUNT, null, $user->id, 'app');

            try {
                Mail::to($user)->send(new WelcomeMail($user));
            } catch (\Throwable) {
            }
        }

        if ($user->isSuspended()) {
            throw ValidationException::withMessages([
                'code' => __('messages.account_suspended_login'),
            ]);
        }

        return response()->json([
            'token' => $user->createToken('app')->plainTextToken,
            'token_type' => 'Bearer',
            'user' => ListingPayload::user($user),
        ]);
    }

    public function onboarding(Request $request, OnboardingService $onboarding): JsonResponse
    {
        $user = $onboarding->complete($request->user(), $request->all());

        return response()->json([
            'data' => ListingPayload::user($user),
        ]);
    }

    public function google(Request $request, AppLoginCode $codes): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'min:32', 'max:200'],
        ]);

        $userId = $codes->pullUserId($data['code']);
        $user = $userId ? User::query()->find($userId) : null;

        if (! $user) {
            throw ValidationException::withMessages([
                'code' => __('messages.login_failed'),
            ]);
        }

        if ($user->isSuspended()) {
            throw ValidationException::withMessages([
                'code' => __('messages.account_suspended_login'),
            ]);
        }

        return response()->json([
            'token' => $user->createToken('app')->plainTextToken,
            'token_type' => 'Bearer',
            'user' => ListingPayload::user($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'data' => ListingPayload::user($request->user()),
        ]);
    }
}
