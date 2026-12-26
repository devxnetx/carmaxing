<?php

namespace App\Services\Wallet;

use App\Models\CompanySetting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Promotions\PromotionCheckoutException;

class WalletLedger
{
    /**
     * The user row must already be locked for update.
     *
     * @param  array<string, mixed>  $links
     */
    public function credit(User $user, int $cents, string $reason, string $description, array $links = []): WalletTransaction
    {
        return $this->move($user, WalletTransaction::CREDIT, $cents, $reason, $description, $links);
    }

    /**
     * @param  array<string, mixed>  $links
     */
    public function debit(User $user, int $cents, string $reason, string $description, array $links = []): WalletTransaction
    {
        if ($cents < 1) {
            throw new PromotionCheckoutException('wallet_insufficient');
        }

        if ($user->suspended_at !== null) {
            throw new PromotionCheckoutException('account_suspended');
        }

        $available = (int) $user->wallet_balance_cents - (int) $user->wallet_hold_cents;

        if ($available < $cents || (int) $user->wallet_balance_cents < 0) {
            throw new PromotionCheckoutException('wallet_insufficient');
        }

        return $this->move($user, WalletTransaction::DEBIT, $cents, $reason, $description, $links);
    }

    /**
     * A refund can take the balance below zero so the credit note still matches the bank.
     *
     * @param  array<string, mixed>  $links
     */
    public function debitAllowingNegative(User $user, int $cents, string $reason, string $description, array $links = []): WalletTransaction
    {
        return $this->move($user, WalletTransaction::DEBIT, $cents, $reason, $description, $links, true);
    }

    /**
     * @param  array<string, mixed>  $links
     */
    private function move(User $user, string $direction, int $cents, string $reason, string $description, array $links, bool $allowNegative = false): WalletTransaction
    {
        $balance = (int) $user->wallet_balance_cents;
        $next = $direction === WalletTransaction::CREDIT ? $balance + $cents : $balance - $cents;

        if (! $allowNegative && $next < 0) {
            throw new PromotionCheckoutException('wallet_insufficient');
        }

        $user->forceFill(['wallet_balance_cents' => $next])->save();

        return WalletTransaction::query()->create([
            'user_id' => $user->id,
            'direction' => $direction,
            'amount_cents' => $cents,
            'balance_after_cents' => $next,
            'reason' => $reason,
            'description' => $description,
            'invoice_id' => $links['invoice_id'] ?? null,
            'credit_note_id' => $links['credit_note_id'] ?? null,
            'listing_id' => $links['listing_id'] ?? null,
            'listing_promotion_id' => $links['listing_promotion_id'] ?? null,
            'ad_campaign_id' => $links['ad_campaign_id'] ?? null,
            'is_test' => $links['is_test'] ?? CompanySetting::testMode(),
            'created_at' => now(),
        ]);
    }
}
