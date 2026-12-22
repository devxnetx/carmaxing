<?php

namespace App\Http\Middleware;

use App\Support\ActingProfile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectPendingStaffInvite
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/*')) {
            return $next($request);
        }

        $user = $request->user();

        if (! $user || $request->routeIs('staff.invite', 'staff.invite.accept', 'staff.invite.decline', 'logout')) {
            return $next($request);
        }

        if (ActingProfile::pendingInvite($user)) {
            return redirect()->route('staff.invite');
        }

        return $next($request);
    }
}
