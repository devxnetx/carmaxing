<?php

namespace App\Services\Ads;

use App\Models\AdCampaign;
use Illuminate\Support\Facades\DB;

class AdCampaignInvoice
{
    public function issue(AdCampaign $campaign): void
    {
        if ($campaign->invoice_number || $campaign->status !== AdCampaign::ACTIVE || $campaign->price_cents === null || ! $campaign->stripe_payment_intent_id) {
            return;
        }

        DB::transaction(function () use ($campaign) {
            $locked = AdCampaign::query()->whereKey($campaign->id)->lockForUpdate()->first();

            if (! $locked || $locked->invoice_number || $locked->status !== AdCampaign::ACTIVE || $locked->price_cents === null || ! $locked->stripe_payment_intent_id) {
                return;
            }

            $prefix = 'C'.now()->year.'-';
            $seq = 1;

            foreach (AdCampaign::query()->where('invoice_number', 'like', $prefix.'%')->lockForUpdate()->pluck('invoice_number') as $number) {
                if (preg_match('/-(\d+)$/', (string) $number, $matches)) {
                    $seq = max($seq, ((int) $matches[1]) + 1);
                }
            }

            $locked->forceFill([
                'invoice_number' => $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
                'issued_at' => now(),
            ])->save();

            $campaign->invoice_number = $locked->invoice_number;
            $campaign->issued_at = $locked->issued_at;
        });
    }
}
