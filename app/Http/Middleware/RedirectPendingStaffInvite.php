<?php

namespace App\Http\Middleware;

use App\Support\ActingProfile;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class RedirectPendingStaffInvite
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/*')) {
            return $next($request);
        }

        $user = $request->user();
        View::share('staffInviteBanner', null);

        if ($user && ! $request->routeIs('staff.invite', 'staff.invite.accept', 'staff.invite.decline')) {
            $invite = ActingProfile::pendingInvite($user);

            if ($invite?->company && (int) $request->session()->get('hide_staff_invite') !== (int) $invite->id) {
                View::share('staffInviteBanner', $invite);
            }
        }

        return $next($request);
    }
}
