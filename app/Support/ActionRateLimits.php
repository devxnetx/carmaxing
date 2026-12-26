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

    /**
     * Requests of the phone app. Mobile operators give many phones the same address, so a signed-in person has
     * their own count, and the limit of the address only stops a flood.
     *
     * @return list<Limit>
     */
    public static function app(Request $request, string $name): array
    {
        $userId = self::actorId($request);

        return array_values(array_filter([
            $userId === null ? null : Limit::perMinute((int) config("rate_limits.{$name}_per_user"))->by('user:'.$userId),
            Limit::perMinute((int) config("rate_limits.{$name}_per_address"))->by('ip:'.$request->ip()),
        ]));
    }

    /**
     * People open a few numbers, a script that collects them opens hundreds. The day limit is
     * high because many phones on one mobile network can share an address.
     *
     * @return list<Limit>
     */
    public static function phoneTaps(Request $request): array
    {
        $userId = self::actorId($request);
        $limits = [];

        foreach (array_filter(['user' => $userId, 'ip' => $request->ip()]) as $kind => $who) {
            $limits[] = Limit::perMinute((int) config('rate_limits.phone_taps_per_minute'))->by("minute:$kind:$who");
            $limits[] = Limit::perHour((int) config('rate_limits.phone_taps_per_hour'))->by("hour:$kind:$who");
            $limits[] = Limit::perDay((int) config('rate_limits.phone_taps_per_day'))->by("day:$kind:$who");
        }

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
