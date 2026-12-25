<?php

namespace App\Support;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;

class ActionRateLimits
{
    /** @return list<Limit> */
    public static function perUserAndIp(Request $request, int $max, string $period): array
    {
        $limits = [];
        $userId = self::actorId($request);

        if ($userId !== null) {
            $limits[] = self::window($max, $period)->by('user:'.$userId);
        }

        $limits[] = self::window($max, $period)->by('ip:'.$request->ip());

        return $limits;
    }

    private static function window(int $max, string $period): Limit
    {
        return $period === 'minute'
            ? Limit::perMinute($max)
            : Limit::perHour($max);
    }

    private static function actorId(Request $request): ?int
    {
        $user = $request->user() ?? ($request->bearerToken() ? $request->user('sanctum') : null);

        return $user?->id;
    }
}
