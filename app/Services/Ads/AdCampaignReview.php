<?php

namespace App\Services\Ads;

use App\Models\AdCampaign;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Wallet\WalletLedger;
use App\Support\AdSpot;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AdCampaignReview
{
    public function __construct(private WalletLedger $ledger) {}

    /**
     * Saves a new link, picture or spot and says if anything changed. For a paid banner that is already approved
     * the change waits for review and the approved banner keeps running. Any other banner is changed directly.
     */
    public function change(AdCampaign $campaign, string $link, ?UploadedFile $desktop, ?UploadedFile $mobile, ?AdSpot $spot = null): bool
    {
        $unused = [];

        $changed = DB::transaction(function () use ($campaign, $link, $desktop, $mobile, $spot, &$unused) {
            $locked = AdCampaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            $spot ??= $locked->shownSpot();
            $waits = $locked->status === AdCampaign::ACTIVE && (int) $locked->price_cents > 0;
            $prefix = $waits ? 'pending_' : '';
            $sameSpot = $spot === $locked->shownSpot();
            $changed = $desktop || $mobile || ! $sameSpot || $link !== $locked->shownLink();

            foreach (['desktop_image_path' => $desktop, 'mobile_image_path' => $mobile] as $column => $file) {
                $path = $locked->{$prefix.$column};
                $drop = $column === 'mobile_image_path' && ! $spot->hasMobile();

                if (! $file && ! $drop && ($sameSpot || ! $waits)) {
                    continue;
                }

                // A waiting picture made for another spot has another size, so it goes too.
                $unused[] = $path;
                $locked->{$prefix.$column} = $drop ? null : $file?->store('campaigns', 'public');
            }

            if (! $waits) {
                $locked->forceFill(['link' => $link, 'spot' => $spot])->save();

                return $changed;
            }

            $locked->pending_link = $link === $locked->link ? null : $link;
            $locked->pending_spot = $spot === $locked->spot ? null : $spot;

            if ($changed) {
                $waiting = $locked->pending_link || $locked->pending_spot || $locked->pending_desktop_image_path || $locked->pending_mobile_image_path;
                $locked->change_requested_at = $waiting ? now() : null;
                $locked->change_refusal_reason = null;
            }

            $locked->save();

            return $changed;
        });

        $this->deleteFiles($unused);
        $campaign->refresh();

        return $changed;
    }

    /** Approves a new banner, or puts the waiting change in the place of the approved banner. */
    public function approve(AdCampaign $campaign, User $admin): void
    {
        $unused = [];

        DB::transaction(function () use ($campaign, $admin, &$unused) {
            $locked = $this->lockForReview($campaign);

            if ($locked->hasWaitingChange()) {
                $spot = $locked->shownSpot();

                foreach (['desktop_image_path', 'mobile_image_path'] as $column) {
                    if ($locked->{'pending_'.$column}) {
                        $unused[] = $locked->{$column};
                        $locked->{$column} = $locked->{'pending_'.$column};
                    }
                }

                if (! $spot->hasMobile()) {
                    $unused[] = $locked->mobile_image_path;
                    $locked->mobile_image_path = null;
                }

                $locked->forceFill(['link' => $locked->shownLink(), 'spot' => $spot, ...$this->noChange()]);
            }

            $locked->forceFill([
                'status' => AdCampaign::ACTIVE,
                'reviewed_at' => now(),
                'reviewed_by' => $admin->name,
                'refusal_reason' => null,
                'change_refusal_reason' => null,
            ])->save();
        });

        $this->deleteFiles($unused);
    }

    /**
     * Refusing a new banner gives the price back to the balance. Refusing a change gives nothing back,
     * because the approved banner keeps running until its views are used up.
     *
     * @return int|null the returned cents, or null when only a change was refused
     */
    public function refuse(AdCampaign $campaign, User $admin, string $reason): ?int
    {
        $unused = [];

        $refund = DB::transaction(function () use ($campaign, $admin, $reason, &$unused) {
            $locked = $this->lockForReview($campaign);
            $locked->forceFill(['reviewed_at' => now(), 'reviewed_by' => $admin->name]);

            if ($locked->hasWaitingChange()) {
                $unused = [$locked->pending_desktop_image_path, $locked->pending_mobile_image_path];
                $locked->forceFill([...$this->noChange(), 'change_refusal_reason' => $reason])->save();

                return null;
            }

            $locked->forceFill(['status' => AdCampaign::REFUSED, 'refusal_reason' => $reason])->save();

            // The full price, unless the banner was already running when it was changed under the old rules.
            $refund = $locked->unusedCents();
            $owner = $refund > 0 && $locked->user_id !== null
                ? User::query()->whereKey($locked->user_id)->lockForUpdate()->first()
                : null;

            if ($owner) {
                $this->ledger->credit($owner, $refund, WalletTransaction::BANNER, (string) $locked->name, [
                    'ad_campaign_id' => $locked->id,
                    'is_test' => WalletTransaction::query()
                        ->where('ad_campaign_id', $locked->id)
                        ->where('direction', WalletTransaction::DEBIT)
                        ->first()?->is_test,
                ]);
            }

            return $refund;
        });

        $this->deleteFiles($unused);

        return $refund;
    }

    private function lockForReview(AdCampaign $campaign): AdCampaign
    {
        $locked = AdCampaign::query()->whereKey($campaign->id)->lockForUpdate()->first();

        if (! $locked || ($locked->status !== AdCampaign::REVIEW && ! $locked->hasWaitingChange())) {
            throw new AdCampaignCheckoutException('campaign_forbidden');
        }

        return $locked;
    }

    /** @return array<string, null> */
    private function noChange(): array
    {
        return [
            'change_requested_at' => null,
            'pending_spot' => null,
            'pending_link' => null,
            'pending_desktop_image_path' => null,
            'pending_mobile_image_path' => null,
        ];
    }

    /** @param  list<string|null>  $paths */
    private function deleteFiles(array $paths): void
    {
        Storage::disk('public')->delete(array_values(array_filter($paths)));
    }
}
