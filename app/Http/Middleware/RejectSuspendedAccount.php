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
    /** What a suspended dealer's owner and staff can still do: leave, change profile, and take or delete their data. */
    private const ALWAYS_ALLOWED = ['logout', 'account.switch', 'profile.switch', 'account.delete.*'];

    private const ALWAYS_ALLOWED_API = ['api/app/logout', 'api/app/profile/switch', 'api/app/account', 'api/app/account/*'];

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

        if ($company?->isHidden() && ! $request->isMethodSafe() && ! $this->alwaysAllowed($request)) {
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

    private function alwaysAllowed(Request $request): bool
    {
        return $request->routeIs(...self::ALWAYS_ALLOWED) || $request->is(...self::ALWAYS_ALLOWED_API);
    }
}
