<?php

namespace App\Services;

use App\Models\ProductEvent;

class ProductFunnel
{
    /**
     * @return array{
     *     days: int,
     *     searches: int,
     *     listing_views: int,
     *     phones: int,
     *     messages: int,
     *     contacts: int,
     *     bids: int,
     *     accounts: int,
     *     boosts_started: int,
     *     boosts_paid: int,
     *     view_rate: float,
     *     contact_rate: float,
     *     pay_rate: float
     * }
     */
    public function lastDays(int $days = 7): array
    {
        $from = now()->subDays(max(1, $days) - 1)->toDateString();
        $counts = ProductEvent::query()
            ->where('occurred_on', '>=', $from)
            ->selectRaw('name, COUNT(*) as aggregate_count')
            ->groupBy('name')
            ->pluck('aggregate_count', 'name');

        $searches = (int) ($counts[ProductEvents::SEARCH] ?? 0);
        $views = (int) ($counts[ProductEvents::LISTING_VIEW] ?? 0);
        $phones = (int) ($counts[ProductEvents::PHONE] ?? 0);
        $messages = (int) ($counts[ProductEvents::MESSAGE] ?? 0);
        $contacts = $phones + $messages;
        $started = (int) ($counts[ProductEvents::BOOST_STARTED] ?? 0);
        $paid = (int) ($counts[ProductEvents::BOOST_PAID] ?? 0);

        return [
            'days' => $days,
            'searches' => $searches,
            'listing_views' => $views,
            'phones' => $phones,
            'messages' => $messages,
            'contacts' => $contacts,
            'bids' => (int) ($counts[ProductEvents::BID] ?? 0),
            'accounts' => (int) ($counts[ProductEvents::ACCOUNT] ?? 0),
            'boosts_started' => $started,
            'boosts_paid' => $paid,
            'view_rate' => $searches > 0 ? round($views / $searches * 100, 1) : 0.0,
            'contact_rate' => $views > 0 ? round($contacts / $views * 100, 1) : 0.0,
            'pay_rate' => $started > 0 ? round($paid / $started * 100, 1) : 0.0,
        ];
    }
}
