<?php

namespace App\Services\Tenders;

use App\Enums\TenderBidStatus;
use App\Enums\TenderStatus;
use App\Mail\TenderBidLeadsMail;
use App\Models\Tender;
use App\Models\TenderBid;
use App\Models\User;
use App\Support\ActingProfile;
use App\Support\TenderRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

class TenderBidService
{
    public function place(Tender $tender, User $user, int $amount): TenderBid
    {
        if (! $tender->isBiddable() || $tender->sellerSuspended()) {
            throw ValidationException::withMessages([
                'amount' => __('tenders.not_biddable'),
            ]);
        }

        if (ActingProfile::belongsToSeller($user, $tender)) {
            throw ValidationException::withMessages([
                'amount' => __('tenders.cannot_bid_own'),
            ]);
        }

        if (! TenderRules::userHasAccepted($user)) {
            throw ValidationException::withMessages([
                'amount' => __('tenders.rules_not_accepted'),
            ]);
        }

        $this->assertValidBidAmount($tender, $amount);

        return DB::transaction(function () use ($tender, $user, $amount) {
            $locked = Tender::query()->lockForUpdate()->findOrFail($tender->id);

            if (! $locked->isBiddable()) {
                throw ValidationException::withMessages([
                    'amount' => __('tenders.not_biddable'),
                ]);
            }

            $this->assertValidBidAmount($locked, $amount);

            $existingActive = TenderBid::query()
                ->where('tender_id', $locked->id)
                ->where('user_id', $user->id)
                ->where('status', TenderBidStatus::Active)
                ->lockForUpdate()
                ->first();

            if ($existingActive) {
                throw ValidationException::withMessages([
                    'amount' => __('tenders.already_has_active_bid'),
                ]);
            }

            $previousHigh = TenderBid::query()
                ->where('tender_id', $locked->id)
                ->where('status', TenderBidStatus::Active)
                ->orderByDesc('amount')
                ->lockForUpdate()
                ->first();

            if ($previousHigh) {
                $previousHigh->update(['status' => TenderBidStatus::Outbid]);
            }

            $bid = TenderBid::query()->create([
                'tender_id' => $locked->id,
                'user_id' => $user->id,
                'amount' => $amount,
                'status' => TenderBidStatus::Active,
            ]);

            $locked->update([
                'current_high_bid_amount' => $amount,
                'bid_count' => (int) $locked->bid_count + 1,
            ]);

            return $bid;
        });
    }

    public function revoke(TenderBid $bid, User $user): void
    {
        if ((int) $bid->user_id !== (int) $user->id) {
            abort(403);
        }

        $bid->load('tender');

        if (! $bid->isRevocable()) {
            throw ValidationException::withMessages([
                'bid' => __('tenders.bid_not_revocable'),
            ]);
        }

        $next = DB::transaction(function () use ($bid) {
            $lockedBid = TenderBid::query()->lockForUpdate()->findOrFail($bid->id);
            $tender = Tender::query()->lockForUpdate()->findOrFail($lockedBid->tender_id);

            if (! $lockedBid->status->isActive() || ! $tender->isBiddable()) {
                throw ValidationException::withMessages([
                    'bid' => __('tenders.bid_not_revocable'),
                ]);
            }

            $lockedBid->update([
                'status' => TenderBidStatus::Revoked,
                'revoked_at' => now(),
            ]);

            $next = $this->nextStandingBid($tender);
            $next?->update(['status' => TenderBidStatus::Active]);
            $tender->syncHighBidCache();

            return $next;
        });

        if ($next) {
            $this->tellNewLeader($next);
        }
    }

    /**
     * For a deleted account: its bids go, and in auctions without a winner yet the next bid leads,
     * the same as after a withdrawal. Call it inside a transaction.
     */
    public function removeAllOf(User $user): void
    {
        $tenders = Tender::query()
            ->whereIn('id', TenderBid::query()->where('user_id', $user->id)->select('tender_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        TenderBid::query()->where('user_id', $user->id)->delete();

        foreach ($tenders as $tender) {
            if (! in_array($tender->status, [TenderStatus::Active, TenderStatus::Ended], true)) {
                continue;
            }

            $hasLeader = $tender->bids()->where('status', TenderBidStatus::Active)->exists();
            $next = $hasLeader ? null : $this->nextStandingBid($tender);
            $next?->update(['status' => TenderBidStatus::Active]);
            $tender->update(['bid_count' => $tender->bids()->count()]);
            $tender->syncHighBidCache();

            if ($next && $tender->isBiddable()) {
                DB::afterCommit(fn () => $this->tellNewLeader($next));
            }
        }
    }

    /**
     * The highest bid that was only overtaken. People who withdrew after it don't want the car any more,
     * so their older bids don't come back.
     */
    private function nextStandingBid(Tender $tender): ?TenderBid
    {
        return TenderBid::query()
            ->where('tender_id', $tender->id)
            ->where('status', TenderBidStatus::Outbid)
            ->whereHas('user', fn ($bidder) => $bidder->whereNull('suspended_at'))
            ->whereNotExists(fn ($later) => $later->selectRaw('1')
                ->from('tender_bids as later')
                ->whereColumn('later.tender_id', 'tender_bids.tender_id')
                ->whereColumn('later.user_id', 'tender_bids.user_id')
                ->whereColumn('later.id', '>', 'tender_bids.id')
                ->where('later.status', TenderBidStatus::Revoked->value))
            ->orderByDesc('amount')
            ->orderBy('id')
            ->lockForUpdate()
            ->first();
    }

    private function tellNewLeader(TenderBid $bid): void
    {
        $user = $bid->user;

        if (! $user?->email) {
            return;
        }

        try {
            Mail::to($user)->locale($user->locale ?: 'bg')->send(new TenderBidLeadsMail($bid, $user));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public function award(Tender $tender, TenderBid $bid): void
    {
        if (! $tender->isOwnedBy(auth()->user())) {
            abort(403);
        }

        if ($tender->status !== TenderStatus::Ended) {
            throw ValidationException::withMessages([
                'bid' => __('tenders.cannot_award_yet'),
            ]);
        }

        if ((int) $bid->tender_id !== (int) $tender->id || ! $bid->status->isActive()) {
            throw ValidationException::withMessages([
                'bid' => __('tenders.invalid_bid'),
            ]);
        }

        if (! $tender->meetsMinimumPrice($bid->amount)) {
            throw ValidationException::withMessages([
                'bid' => __('tenders.below_minimum_price'),
            ]);
        }

        DB::transaction(function () use ($tender, $bid) {
            $locked = Tender::query()->lockForUpdate()->findOrFail($tender->id);
            $bid = TenderBid::query()->lockForUpdate()->find($bid->id);

            // Two clicks at once, or a bidder who deleted the account a moment ago.
            if ($locked->status !== TenderStatus::Ended || ! $bid?->status->isActive()) {
                throw ValidationException::withMessages([
                    'bid' => __('tenders.invalid_bid'),
                ]);
            }

            TenderBid::query()
                ->where('tender_id', $locked->id)
                ->where('status', TenderBidStatus::Active)
                ->where('id', '!=', $bid->id)
                ->update(['status' => TenderBidStatus::Lost]);

            $bid->update(['status' => TenderBidStatus::Won]);

            $locked->update([
                'status' => TenderStatus::Awarded,
                'winning_bid_id' => $bid->id,
                'awarded_at' => now(),
            ]);
        });
    }

    private function assertValidBidAmount(Tender $tender, int $amount): void
    {
        $minimum = $tender->minimumNextBidAmount();
        $increment = (int) $tender->bid_increment;

        if ($amount < $minimum) {
            throw ValidationException::withMessages([
                'amount' => __('tenders.bid_too_low', ['min' => number_format($minimum)]),
            ]);
        }

        if (! $tender->isValidBidAmount($amount)) {
            throw ValidationException::withMessages([
                'amount' => __('tenders.bid_increment_invalid', ['step' => number_format($increment)]),
            ]);
        }
    }
}
