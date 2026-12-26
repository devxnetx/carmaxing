<?php

namespace App\Http\Controllers\AppApi;

use App\Enums\ListingStatus;
use App\Http\Controllers\Controller;
use App\Models\FavoriteListing;
use App\Models\Listing;
use App\Models\Tender;
use App\Rules\BulgarianPhoneLocal;
use App\Services\AdFormHelp;
use App\Services\Emails\EmailPreferences;
use App\Services\ListingAnalyticsService;
use App\Services\ListingLifecycle;
use App\Services\ListingPersistenceService;
use App\Services\PartsForSale;
use App\Services\VehicleModifications;
use App\Services\VinDecoder;
use App\Services\VinDuplicate;
use App\Support\ActingProfile;
use App\Support\AppApi\ListingPayload;
use App\Support\Money;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    /** What the form of a new ad can fill in by itself. */
    public function adForm(Request $request, AdFormHelp $help): JsonResponse
    {
        return response()->json(['data' => [
            'location' => $help->lastLocation($request->user()),
            'can_sell_parts' => PartsForSale::allowed($request->user()),
        ]]);
    }

    public function similarPrice(Request $request, AdFormHelp $help): JsonResponse
    {
        return response()->json(['data' => $help->similarPrice($request)]);
    }

    /** Reads the car from its VIN. The VIN is not in the address, so it stays out of logs. */
    public function vin(Request $request, VinDecoder $decoder): JsonResponse
    {
        return response()->json(['data' => $decoder->decode((string) $request->string('vin'))]);
    }

    public function modifications(Request $request, VehicleModifications $modifications): JsonResponse
    {
        return response()->json(['data' => $modifications->forForm($request)]);
    }

    public function listings(Request $request): JsonResponse
    {
        $perPage = min(max($request->integer('per_page', 20), 1), 50);
        $actor = $request->user();
        $acting = ActingProfile::company($actor);
        $page = Listing::query()
            ->knownToApp()
            ->when($acting, fn ($query) => $query->where('user_id', $acting->user_id)->where('company_id', $acting->id))
            ->when(! $acting, function ($query) use ($actor) {
                $query->where('user_id', $actor->id);
                if ($actor->isCompany()) {
                    $query->whereNull('company_id');
                }
            })
            ->with(['brand', 'model', 'images', 'activePromotion'])
            ->latest()
            ->paginate($perPage);

        $ids = $page->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $favorited = FavoriteListing::query()
            ->where('user_id', $request->user()->id)
            ->whereIn('listing_id', $ids)
            ->pluck('listing_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $windows = app(ListingAnalyticsService::class)->windows($ids);
        $life = app(ListingLifecycle::class);
        $canSpend = ActingProfile::canSpend($request->user());
        $bumpPrice = Money::euros($life->bumpPriceCents());
        $renewalPrice = Money::euros($life->renewalPriceCents());
        $payload = ListingPayload::page($page, $favorited);
        $payload['data'] = $page->getCollection()->values()->map(function (Listing $listing, int $index) use ($payload, $windows, $canSpend, $bumpPrice, $renewalPrice) {
            $recent = $windows[(int) $listing->id];

            return [
                ...$payload['data'][$index],
                'status' => $listing->status?->value,
                'views_7' => $recent['views_7'],
                'views_30' => $recent['views_30'],
                'phone_7' => $recent['phone_7'],
                'phone_30' => $recent['phone_30'],
                'messages_7' => $recent['messages_7'],
                'messages_30' => $recent['messages_30'],
                'expires_at' => $listing->expires_at?->toIso8601String(),
                'free_renewal_used' => (bool) $listing->free_renewal_used,
                'ad_expired' => $listing->adExpired(),
                'can_bump' => $canSpend && $listing->status?->isPublic() && ! $listing->adExpired(),
                'can_renew_free' => ! $listing->free_renewal_used && $listing->expires_at !== null && $listing->status !== ListingStatus::Sold,
                'can_renew_paid' => $canSpend && $listing->free_renewal_used && $listing->status !== ListingStatus::Sold,
                'can_restart_auction' => $listing->auctionCanRestart() && ! $listing->adExpired(),
                'bump_price_label' => $bumpPrice,
                'renewal_price_label' => $renewalPrice,
            ];
        })->all();

        return response()->json($payload);
    }

    public function tenders(Request $request): JsonResponse
    {
        $tenders = Tender::query()
            ->where('user_id', $request->user()->id)
            ->with(['brand', 'model'])
            ->latest()
            ->get();

        return response()->json([
            'data' => $tenders->map(fn (Tender $tender) => [
                'id' => $tender->id,
                'vehicle' => $tender->vehicleName(),
                'reference' => $tender->reference_number,
                'status' => $tender->status?->value,
            ])->values()->all(),
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($request->input('phone') === '') {
            $request->merge(['phone' => null]);
        }

        $rules = [
            'locale' => ['required', 'in:bg,en'],
        ];

        if ($user->isPrivate()) {
            $rules['phone'] = ['nullable', 'string', new BulgarianPhoneLocal];
        }

        $data = $request->validate($rules);

        if (array_key_exists('phone', $data)) {
            $data['phone'] = filled($data['phone']) ? PhoneNumber::fromLocalPart($data['phone']) : null;
        }

        $user->update($data);

        return response()->json([
            'data' => ListingPayload::user($user->fresh()),
        ]);
    }

    public function updateSubscription(Request $request, EmailPreferences $preferences): JsonResponse
    {
        $validated = $request->validate([
            'key' => ['required', Rule::in(EmailPreferences::COLUMNS)],
            'enabled' => ['required', 'boolean'],
        ]);

        $user = $request->user();
        $preferences->set($user, EmailPreferences::kindOf($validated['key']), $request->boolean('enabled'), 'app');

        return response()->json([
            'data' => ListingPayload::user($user->fresh()),
        ]);
    }

    public function showListing(Request $request, string $id): JsonResponse
    {
        $listing = $this->ownedListing($request, $id);

        return response()->json([
            'data' => ListingPayload::editor($listing),
        ]);
    }

    public function updateListing(Request $request, string $id, ListingPersistenceService $persistence): JsonResponse
    {
        $listing = $this->ownedListing($request, $id);

        if ($conflict = $this->vinConflict($request, $listing->id, $listing->status === ListingStatus::Published)) {
            return $conflict;
        }

        $persistence->persist($listing, $request, $request->user());

        return response()->json($this->withPhotoErrors([
            'data' => ['id' => $listing->id, 'status' => $listing->fresh()->status->value],
        ], $persistence));
    }

    public function storeListing(Request $request, ListingPersistenceService $persistence): JsonResponse
    {
        $this->readyToPublish($request);

        if ($conflict = $this->vinConflict($request, null, true)) {
            return $conflict;
        }

        $listing = $persistence->persist(new Listing, $request, $request->user());
        $listing->publish();
        $listing->load(['brand', 'model', 'images', 'features', 'company', 'latestPriceChange']);

        return response()->json($this->withPhotoErrors([
            'data' => ListingPayload::card($listing, false),
        ], $persistence), 201);
    }

    /** @param  array<string, mixed>  $payload */
    private function withPhotoErrors(array $payload, ListingPersistenceService $persistence): array
    {
        if ($persistence->photoErrors !== []) {
            $payload['photo_errors'] = $persistence->photoErrors;
        }

        return $payload;
    }

    public function archiveListing(Request $request, string $id): JsonResponse
    {
        $listing = $this->ownedListing($request, $id);
        $listing->archive($request->string('cancel_reason')->toString());

        return response()->json(['data' => ['id' => $listing->id, 'status' => $listing->status->value]]);
    }

    public function sellListing(Request $request, string $id): JsonResponse
    {
        $listing = $this->ownedListing($request, $id);
        $listing->markSold($request->string('cancel_reason')->toString());

        return response()->json(['data' => ['id' => $listing->id, 'status' => $listing->status->value]]);
    }

    public function publishListing(Request $request, string $id): JsonResponse
    {
        $listing = $this->ownedListing($request, $id);
        abort_unless($listing->status->isInactive(), 422);

        if ($listing->adExpired()) {
            return response()->json([
                'message' => __('messages.listing_expired'),
                'code' => 'listing_expired',
            ], 422);
        }

        if (! $request->boolean('confirm_duplicate_vin')) {
            $other = app(VinDuplicate::class)->other($listing->vin, $listing->id);

            if ($other) {
                return response()->json([
                    'message' => __('messages.vin_duplicate'),
                    'code' => 'vin_duplicate',
                    'listing' => app(VinDuplicate::class)->flash($other),
                ], 422);
            }
        }

        $listing->publish();

        return response()->json(['data' => ['id' => $listing->id, 'status' => $listing->status->value]]);
    }

    /** One part of a car for parts is sold, or is for sale again. */
    public function markPart(Request $request, string $id, string $part, PartsForSale $parts): JsonResponse
    {
        $marked = $parts->markSold($this->ownedListing($request, $id), $part, $request->boolean('sold'));

        return response()->json(['data' => ListingPayload::part($marked)]);
    }

    private function readyToPublish(Request $request): void
    {
        abort_unless($request->user()->onboarding_completed_at, 403, __('messages.onboarding_required'));
    }

    private function vinConflict(Request $request, ?int $exceptId, bool $publishing): ?JsonResponse
    {
        $duplicates = app(VinDuplicate::class);
        $other = $duplicates->unconfirmed($request, $exceptId, $publishing);

        if (! $other) {
            return null;
        }

        return response()->json([
            'message' => __('messages.vin_duplicate'),
            'code' => 'vin_duplicate',
            'listing' => $duplicates->flash($other),
        ], 422);
    }

    private function ownedListing(Request $request, string $id): Listing
    {
        $listing = Listing::query()->findOrFail($id);
        abort_unless(ActingProfile::managesListing($request->user(), $listing), 404);

        return $listing;
    }
}
