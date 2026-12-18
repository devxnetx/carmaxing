<?php

namespace App\Http\Controllers\AppApi;

use App\Enums\ListingStatus;
use App\Http\Controllers\Controller;
use App\Models\FavoriteListing;
use App\Models\Listing;
use App\Models\Tender;
use App\Rules\BulgarianPhoneLocal;
use App\Services\ListingChat;
use App\Services\ListingPersistenceService;
use App\Support\AppApi\ListingPayload;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function listings(Request $request): JsonResponse
    {
        $perPage = min(max($request->integer('per_page', 20), 1), 50);
        $page = Listing::query()
            ->where('user_id', $request->user()->id)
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

        $payload = ListingPayload::page($page, $favorited);
        $payload['data'] = $page->getCollection()->values()->map(function (Listing $listing, int $index) use ($payload) {
            return [
                ...$payload['data'][$index],
                'status' => $listing->status?->value,
            ];
        })->all();

        return response()->json($payload);
    }

    public function savedSearches(Request $request): JsonResponse
    {
        $searches = $request->user()->savedSearches()->latest()->get();

        return response()->json([
            'data' => $searches->map(fn ($search) => [
                'id' => $search->id,
                'name' => $search->name,
                'alert_enabled' => (bool) $search->alert_enabled,
                'last_match_count' => $search->last_match_count,
            ])->values()->all(),
        ]);
    }

    public function searchHistory(Request $request): JsonResponse
    {
        $searches = $request->user()->searchHistories()->orderByDesc('searched_at')->get();

        return response()->json([
            'data' => $searches->map(fn ($search) => [
                'id' => $search->id,
                'label' => $search->label,
                'searched_at' => $search->searched_at?->toIso8601String(),
            ])->values()->all(),
        ]);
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
        if ($user->isPrivate()) {
            $data['phone'] = filled($data['phone'] ?? null)
                ? PhoneNumber::fromLocalPart($data['phone'])
                : null;
        } else {
            unset($data['phone']);
        }

        $user->update($data);

        return response()->json([
            'data' => ListingPayload::user($user->fresh()),
        ]);
    }

    public function updateSubscription(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'key' => ['required', 'in:subscribe_price_digest,subscribe_new_listings_digest,subscribe_news'],
            'enabled' => ['required', 'boolean'],
        ]);

        $user = $request->user();
        $user->update([
            $validated['key'] => $validated['enabled'],
        ]);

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
        $persistence->persist($listing, $request, $request->user());

        return response()->json([
            'data' => ['id' => $listing->id, 'status' => $listing->fresh()->status->value],
        ]);
    }

    public function storeListing(Request $request, ListingPersistenceService $persistence): JsonResponse
    {
        $this->readyToPublish($request);

        $listing = $persistence->persist(new Listing, $request, $request->user());
        $listing->publish();
        $listing->load(['brand', 'model', 'images']);

        return response()->json([
            'data' => ListingPayload::card($listing, false),
        ], 201);
    }

    public function archiveListing(Request $request, string $id): JsonResponse
    {
        $listing = $this->ownedListing($request, $id);
        $listing->archive();

        return response()->json(['data' => ['id' => $listing->id, 'status' => $listing->status->value]]);
    }

    public function sellListing(Request $request, string $id, ListingChat $chat): JsonResponse
    {
        $listing = $this->ownedListing($request, $id);
        $listing->update([
            'status' => ListingStatus::Sold,
            'archived_at' => now(),
        ]);
        $chat->closeForListing($listing);

        return response()->json(['data' => ['id' => $listing->id, 'status' => $listing->status->value]]);
    }

    public function publishListing(Request $request, string $id): JsonResponse
    {
        $listing = $this->ownedListing($request, $id);
        abort_unless($listing->status->isInactive(), 422);
        $listing->publish();

        return response()->json(['data' => ['id' => $listing->id, 'status' => $listing->status->value]]);
    }

    private function readyToPublish(Request $request): void
    {
        abort_unless($request->user()->onboarding_completed_at, 403, 'Завършете профила преди да публикувате.');
    }

    private function ownedListing(Request $request, string $id): Listing
    {
        return Listing::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);
    }
}
