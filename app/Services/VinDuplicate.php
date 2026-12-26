<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Models\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VinDuplicate
{
    public static function normalize(?string $vin): ?string
    {
        $vin = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $vin));

        if (strlen($vin) < 5) {
            return null;
        }

        return substr($vin, 0, 17);
    }

    public function other(?string $vin, ?int $exceptId = null): ?Listing
    {
        $normalized = self::normalize($vin);

        if ($normalized === null) {
            return null;
        }

        return Listing::query()
            ->where('status', ListingStatus::Published)
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->where(function ($query) use ($normalized) {
                $query->where('vin', $normalized)
                    ->orWhereRaw(
                        "upper(replace(replace(replace(ifnull(vin, ''), '-', ''), ' ', ''), '.', '')) = ?",
                        [$normalized],
                    );
            })
            ->first();
    }

    public function unconfirmed(Request $request, ?int $exceptId, bool $publishing): ?Listing
    {
        if (! $publishing || $request->boolean('confirm_duplicate_vin')) {
            return null;
        }

        $vin = $request->input('vin');

        // Validation answers anything that isn't text.
        return is_string($vin) ? $this->other($vin, $exceptId) : null;
    }

    public function hold(Request $request, Listing $listing): ?RedirectResponse
    {
        if ($request->boolean('confirm_duplicate_vin')) {
            return null;
        }

        $other = $this->other($listing->vin, $listing->id);

        if (! $other) {
            return null;
        }

        return back()
            ->with('vin_match', $this->flash($other))
            ->with('error', __('messages.vin_duplicate'));
    }

    /** @return array{id: int, url: string, title: string} */
    public function flash(Listing $listing): array
    {
        return [
            'id' => $listing->id,
            'url' => route('listings.show', $listing),
            'title' => $listing->composeDisplayTitle(),
        ];
    }
}
