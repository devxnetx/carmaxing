<?php

namespace App\Services\Wallet;

use App\Models\AdCampaign;
use App\Models\ListingPromotion;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class SpendingHistory
{
    /**
     * @return Collection<int, array{id: int|string, reason: string, description: string, listing_title: ?string, amount_label: string, balance_label: ?string, spent_at: ?Carbon, detail: ?string}>
     */
    public function forUser(User $user): Collection
    {
        $wallet = WalletTransaction::query()
            ->where('user_id', $user->id)
            ->where('direction', WalletTransaction::DEBIT)
            ->whereIn('reason', [
                WalletTransaction::BOOST,
                WalletTransaction::BANNER,
                WalletTransaction::AUCTION_RENEWAL,
                WalletTransaction::BUMP,
                WalletTransaction::LISTING_RENEWAL,
            ])
            ->with(['listing', 'promotion'])
            ->get()
            ->map(fn (WalletTransaction $row) => [
                'id' => $row->id,
                'reason' => $row->reason,
                'description' => (string) $row->description,
                'listing_title' => $row->listing?->title,
                'amount_label' => Money::euros((int) $row->amount_cents),
                'balance_label' => Money::euros((int) $row->balance_after_cents),
                'spent_at' => $row->created_at,
                'detail' => $this->walletDetail($row),
            ]);

        $boosts = ListingPromotion::query()
            ->where('user_id', $user->id)
            ->where('status', ListingPromotion::ACTIVE)
            ->where(function ($query) {
                $query->whereNotNull('invoice_number')
                    ->orWhereNotNull('stripe_payment_intent_id')
                    ->orWhereNotNull('stripe_checkout_session_id');
            })
            ->with('listing')
            ->get()
            ->map(function (ListingPromotion $promotion) {
                $title = $promotion->listing?->title;

                return [
                    'id' => 'boost-'.$promotion->id,
                    'reason' => WalletTransaction::BOOST,
                    'description' => $title ? $promotion->plan_name.' — '.$title : (string) $promotion->plan_name,
                    'listing_title' => $title,
                    'amount_label' => Money::euros((int) $promotion->price_cents),
                    'balance_label' => null,
                    'spent_at' => $promotion->starts_at ?? $promotion->created_at,
                    'detail' => trim(implode(' · ', array_filter([
                        $promotion->listing?->vin ? __('messages.invoice_vin', ['vin' => $promotion->listing->vin]) : null,
                        $promotion->paymentState() === 'active'
                            ? __('messages.boost_active_until', ['name' => $promotion->plan_name, 'date' => $promotion->ends_at?->timezone('Europe/Sofia')->format('d.m.Y')])
                            : __('messages.payment_expired'),
                    ]))),
                ];
            });

        $banners = AdCampaign::query()
            ->where('user_id', $user->id)
            ->where('status', AdCampaign::ACTIVE)
            ->whereNotNull('price_cents')
            ->where(function ($query) {
                $query->whereNotNull('invoice_number')
                    ->orWhereNotNull('stripe_payment_intent_id')
                    ->orWhereNotNull('stripe_checkout_session_id');
            })
            ->get()
            ->map(fn (AdCampaign $campaign) => [
                'id' => 'banner-'.$campaign->id,
                'reason' => WalletTransaction::BANNER,
                'description' => (string) $campaign->name,
                'listing_title' => $campaign->spot?->label(),
                'amount_label' => Money::euros((int) $campaign->price_cents),
                'balance_label' => null,
                'spent_at' => $campaign->issued_at ?? $campaign->starts_at ?? $campaign->created_at,
                'detail' => __('ads.impressions_progress', [
                    'served' => number_format((int) $campaign->impressions_served),
                    'limit' => number_format((int) $campaign->impression_limit),
                ]),
            ]);

        return $wallet->concat($boosts)->concat($banners)
            ->sortByDesc(fn (array $row) => $row['spent_at']?->getTimestamp() ?? 0)
            ->values();
    }

    private function walletDetail(WalletTransaction $row): ?string
    {
        if ($row->reason === WalletTransaction::BOOST && $row->promotion) {
            $start = $row->promotion->starts_at?->timezone('Europe/Sofia')->format('d.m.Y');
            $end = $row->promotion->ends_at?->timezone('Europe/Sofia')->format('d.m.Y');

            return implode(' · ', array_filter([
                $row->listing?->vin ? __('messages.invoice_vin', ['vin' => $row->listing->vin]) : null,
                $start && $end ? __('messages.invoice_period', ['start' => $start, 'end' => $end]) : null,
            ])) ?: null;
        }

        if ($row->reason === WalletTransaction::BUMP) {
            return $row->created_at?->timezone('Europe/Sofia')->format('d.m.Y');
        }

        return null;
    }
}
