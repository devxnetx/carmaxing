<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\AuthenticatedAccounts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RememberAuthenticatedAccounts
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            AuthenticatedAccounts::sync($user);
        }

        if (AuthenticatedAccounts::adding() && $this->leavesAddFlow($request)) {
            $request->session()->forget(AuthenticatedAccounts::ADDING_KEY);
        }

        return $next($request);
    }

    private function leavesAddFlow(Request $request): bool
    {
        if ($request->is('login', 'login/*', 'auth/*')) {
            return false;
        }

        if ($request->prefetch() || $request->ajax() || $request->expectsJson()) {
            return false;
        }

        $destination = strtolower((string) $request->headers->get('Sec-Fetch-Dest', ''));

        return $destination === '' || $destination === 'document';
    }
}
