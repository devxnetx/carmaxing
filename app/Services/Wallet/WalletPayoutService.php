<?php

namespace App\Services\Wallet;

use App\Models\Invoice;
use App\Models\StripePayout;

class WalletPayoutService
{
    public function __construct(private WalletCheckoutGateway $gateway) {}

    public function attach(string $payoutId): void
    {
        if ($payoutId === '') {
            return;
        }

        $remote = $this->gateway->payout($payoutId);

        StripePayout::query()->updateOrCreate(
            ['stripe_payout_id' => $remote['id']],
            [
                'net_cents' => $remote['net_cents'],
                'fee_cents' => $remote['fee_cents'],
                'gross_cents' => $remote['fee_cents'] === null ? null : $remote['net_cents'] + $remote['fee_cents'],
                'paid_at' => $remote['paid_at'],
                'is_test' => $remote['is_test'],
            ],
        );

        if ($remote['charge_ids'] === []) {
            return;
        }

        Invoice::query()
            ->whereIn('stripe_charge_id', $remote['charge_ids'])
            ->update(['stripe_payout_id' => $remote['id']]);
    }
}
