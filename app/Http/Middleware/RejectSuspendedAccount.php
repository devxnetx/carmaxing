<?php

namespace App\Http\Middleware;

use App\Support\ActingProfile;
use App\Support\AuthenticatedAccounts;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RejectSuspendedAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if ($user->suspended_at !== null) {
            $token = $user->currentAccessToken();

            if ($token && method_exists($token, 'delete')) {
                $token->delete();
            }

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => __('messages.account_suspended'),
                ], 403);
            }

            if (AuthenticatedAccounts::logoutCurrent()) {
                return redirect()->route('dashboard')->withErrors([
                    'email' => __('messages.account_suspended_login'),
                ]);
            }

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => __('messages.account_suspended_login'),
            ]);
        }

        $company = ActingProfile::company($user, $request);

        if ($company?->suspended_at !== null && ! $request->isMethodSafe()) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => __('messages.account_suspended'),
                ], 403);
            }

            return back()->withErrors([
                'suspended' => __('messages.account_suspended'),
            ]);
        }

        return $next($request);
    }
}
