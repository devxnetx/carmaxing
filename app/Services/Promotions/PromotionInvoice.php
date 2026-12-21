<?php

namespace App\Services\Promotions;

use App\Models\ListingPromotion;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PromotionInvoice
{
    /** @return Collection<int, ListingPromotion> */
    public function history(User $user): Collection
    {
        $payments = ListingPromotion::query()
            ->where('user_id', $user->id)
            ->where('status', ListingPromotion::ACTIVE)
            ->where(function ($query) {
                $query->whereNotNull('invoice_number')
                    ->orWhereNotNull('stripe_payment_intent_id')
                    ->orWhereNotNull('stripe_checkout_session_id');
            })
            ->with('listing')
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->get();

        foreach ($payments as $payment) {
            $this->issue($payment);
        }

        return $payments;
    }

    public function issue(ListingPromotion $promotion): void
    {
        if ($promotion->invoice_number || $promotion->status !== ListingPromotion::ACTIVE) {
            return;
        }

        if (! $promotion->stripe_payment_intent_id && ! $promotion->stripe_checkout_session_id) {
            return;
        }

        DB::transaction(function () use ($promotion) {
            $locked = ListingPromotion::query()->whereKey($promotion->id)->lockForUpdate()->first();

            if (! $locked || $locked->invoice_number || $locked->status !== ListingPromotion::ACTIVE) {
                return;
            }

            if (! $locked->stripe_payment_intent_id && ! $locked->stripe_checkout_session_id) {
                return;
            }

            $year = ($locked->starts_at ?? now())->year;
            $prefix = $year.'-';
            $seq = 1;

            foreach (ListingPromotion::query()->where('invoice_number', 'like', $prefix.'%')->lockForUpdate()->pluck('invoice_number') as $number) {
                if (preg_match('/-(\d+)$/', (string) $number, $matches)) {
                    $seq = max($seq, ((int) $matches[1]) + 1);
                }
            }

            $locked->forceFill([
                'invoice_number' => $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
                'issued_at' => $locked->starts_at ?? now(),
            ])->save();

            $promotion->invoice_number = $locked->invoice_number;
            $promotion->issued_at = $locked->issued_at;
        });
    }
}
