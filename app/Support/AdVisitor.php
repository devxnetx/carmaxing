<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

class AdVisitor
{
    public function shouldCount(string $bucket, string $kind): bool
    {
        if ($this->isRobot()) {
            return false;
        }

        return ! Cache::has($this->cacheKey($bucket, $kind));
    }

    public function remember(string $bucket, string $kind): void
    {
        $minutes = max(1, (int) config('ads.repeat_minutes', 10));

        Cache::put($this->cacheKey($bucket, $kind), true, now()->addMinutes($minutes));
    }

    public function isRobot(): bool
    {
        $agent = strtolower((string) request()->userAgent());

        if ($agent === '') {
            return false;
        }

        return preg_match('/bot|spider|crawler|slurp|wget|curl\//', $agent) === 1;
    }

    private function cacheKey(string $bucket, string $kind): string
    {
        $request = request();
        $identity = sha1((string) $request->ip().'|'.(string) $request->userAgent().'|'.session()->getId());

        return 'ad-'.$kind.'-'.$bucket.'-'.$identity;
    }
}
