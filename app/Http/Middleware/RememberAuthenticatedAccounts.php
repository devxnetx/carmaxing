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

        if (AuthenticatedAccounts::adding() && ! $request->is('login', 'login/*', 'auth/*')) {
            $request->session()->forget(AuthenticatedAccounts::ADDING_KEY);
        }

        return $next($request);
    }
}
