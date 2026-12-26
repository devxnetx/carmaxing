<?php

namespace App\Services\Accounting;

use App\Models\Invoice;
use App\Models\WalletTransaction;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * What every customer had, added, spent and got back in a month.
 * The closing balance is money that was paid in but not used yet.
 * Movements from Stripe test payments are left out.
 */
class WalletMovements
{
    public const SPENT = [
        WalletTransaction::BOOST,
        WalletTransaction::BUMP,
        WalletTransaction::LISTING_RENEWAL,
        WalletTransaction::BANNER,
        WalletTransaction::AUCTION_RENEWAL,
    ];

    /** @return Collection<int, array<string, mixed>> */
    public function between(CarbonInterface $start, CarbonInterface $end): Collection
    {
        return WalletTransaction::query()
            ->with('user.company')
            ->where('is_test', false)
            ->where('created_at', '<', $end)
            ->orderBy('id')
            ->get()
            ->groupBy('user_id')
            ->map(function (Collection $rows) use ($start) {
                $before = $rows->filter(fn (WalletTransaction $row) => $row->created_at->lt($start));
                $during = $rows->reject(fn (WalletTransaction $row) => $row->created_at->lt($start));
                $user = $rows->first()->user;
                // A deleted account has no name any more. Its invoices still say who paid.
                $invoice = $user?->account_deleted_at ? Invoice::query()->where('user_id', $user->id)->latest('id')->first() : null;
                $known = [WalletTransaction::TOPUP, WalletTransaction::REFUND, ...self::SPENT];

                return [
                    'customer' => (string) ($invoice?->customer_name ?: $user?->company?->name ?: $user?->name),
                    'eik' => (string) ($invoice?->customer_eik ?: $user?->company?->eik),
                    'opening' => $this->sum($before),
                    'topup' => $this->sum($during->where('reason', WalletTransaction::TOPUP)),
                    'spent' => array_combine(self::SPENT, array_map(
                        fn (string $reason) => -$this->sum($during->where('reason', $reason)),
                        self::SPENT,
                    )),
                    'refund' => -$this->sum($during->where('reason', WalletTransaction::REFUND)),
                    'other' => $this->sum($during->whereNotIn('reason', $known)),
                    'closing' => $this->sum($rows),
                    'moved' => $during->isNotEmpty(),
                ];
            })
            ->filter(fn (array $row) => $row['moved'] || $row['closing'] !== 0)
            ->sortBy('customer')
            ->values();
    }

    /** @param  Collection<int, WalletTransaction>  $rows */
    private function sum(Collection $rows): int
    {
        return (int) $rows->sum(fn (WalletTransaction $row) => $row->direction === WalletTransaction::CREDIT
            ? (int) $row->amount_cents
            : -(int) $row->amount_cents);
    }
}
