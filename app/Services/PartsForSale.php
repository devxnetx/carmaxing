<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\ListingPart;
use App\Models\User;
use App\Support\ActingProfile;
use App\Support\CarParts;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The parts of a car for parts: who may offer them, what the form sends and which ones are sold. */
class PartsForSale
{
    public const STATES = ['available', 'missing', 'sold'];

    /** Companies only, until a lawyer confirms who may take cars apart. */
    public static function allowed(?User $user, ?Listing $listing = null): bool
    {
        return $listing?->for_parts || ActingProfile::company($user) !== null;
    }

    /** Whether the ad is one for parts after saving. An older app version doesn't say, so it stays as it is. */
    public function wanted(Listing $listing, Request $request): bool
    {
        return $request->filled('for_parts') ? $request->boolean('for_parts') : (bool) $listing->for_parts;
    }

    /** @return array<string, mixed> */
    public function rules(bool $forParts): array
    {
        return [
            'for_parts' => ['nullable', 'boolean'],
            'parts' => ['nullable', 'array'],
            'parts.*' => ['array'],
            'parts.*.state' => ['nullable', Rule::in(self::STATES)],
            'parts.*.price' => ['nullable', 'integer', 'min:1', 'max:'.CarParts::HIGHEST_PRICE],
            ...($forParts ? ['pricing_type' => ['nullable', 'in:fixed,negotiable']] : []),
        ];
    }

    public function check(Listing $listing, Request $request, ?User $user): void
    {
        if (! $this->wanted($listing, $request)) {
            return;
        }

        if (! self::allowed($user, $listing)) {
            $this->refuse('for_parts', 'parts_companies_only');
        }

        if ($listing->exists && ! $listing->for_parts) {
            if ($listing->auctionIsOpen() || $listing->bids()->exists()) {
                $this->refuse('for_parts', 'parts_not_with_auction');
            }

            if ($listing->activePromotion()->exists()) {
                $this->refuse('for_parts', 'parts_not_with_promotion');
            }
        }

        $offered = collect($this->sent($request))->contains(fn (array $part) => $part['state'] !== 'missing');

        if (! $offered && ($request->has('parts') || $listing->parts()->doesntExist())) {
            $this->refuse('parts', 'parts_none');
        }
    }

    /** Saves what the form sent. A part that isn't mentioned stays as it is. */
    public function save(Listing $listing, Request $request): void
    {
        if (! $listing->for_parts) {
            return;
        }

        $saved = $listing->parts()->get()->keyBy('part');

        foreach ($this->sent($request) as $code => $part) {
            if ($part['state'] === 'missing') {
                $saved->get($code)?->delete();

                continue;
            }

            $listing->parts()->updateOrCreate(['part' => $code], [
                'price' => $part['price'],
                'sold_at' => $part['state'] === 'sold' ? ($saved->get($code)->sold_at ?? now()) : null,
            ]);
        }

        $listing->unsetRelation('parts');
    }

    public function markSold(Listing $listing, string $code, bool $sold): ListingPart
    {
        $part = $listing->parts()->where('part', $code)->firstOrFail();
        $part->update(['sold_at' => $sold ? ($part->sold_at ?? now()) : null]);
        // The saved pages and result counts are renewed when the ad itself changes.
        $listing->touch();
        app(ListingShowService::class)->forget($listing);

        return $part;
    }

    /** @return array<string, array{state: string, price: ?int}> */
    private function sent(Request $request): array
    {
        $parts = [];

        foreach ((array) $request->input('parts', []) as $code => $part) {
            if (CarParts::known($code) && is_array($part)) {
                $parts[$code] = [
                    'state' => $part['state'] ?? 'missing',
                    'price' => filled($part['price'] ?? null) ? (int) $part['price'] : null,
                ];
            }
        }

        return $parts;
    }

    private function refuse(string $field, string $text): never
    {
        throw ValidationException::withMessages([$field => __('messages.'.$text)]);
    }
}
