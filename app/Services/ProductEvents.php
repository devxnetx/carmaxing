<?php

namespace App\Services;

use App\Models\ProductEvent;
use Illuminate\Http\Request;

class ProductEvents
{
    public const SEARCH = 'search';

    public const LISTING_VIEW = 'listing_view';

    public const PHONE = 'phone';

    public const MESSAGE = 'message';

    public const BID = 'bid';

    public const ACCOUNT = 'account_created';

    public const BOOST_STARTED = 'boost_started';

    public const BOOST_PAID = 'boost_paid';

    public function record(string $name, ?int $listingId, ?int $userId, string $source): void
    {
        try {
            ProductEvent::query()->create([
                'name' => $name,
                'occurred_on' => now()->toDateString(),
                'listing_id' => $listingId,
                'user_id' => $userId,
                'source' => mb_substr($source, 0, 40),
                'created_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    public function source(?Request $request = null): string
    {
        $request ??= request();
        $channel = $request->is('api/*') ? 'app' : 'web';
        $utm = $request->hasSession() ? $request->session()->get('acquisition.source') : null;

        if (is_string($utm) && $utm !== '') {
            return mb_substr($channel.':'.$utm, 0, 40);
        }

        return $channel;
    }
}
