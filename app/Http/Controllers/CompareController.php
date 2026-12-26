<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Services\CompareService;
use App\Support\ComparePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CompareController extends Controller
{
    public function __construct(
        private CompareService $compare,
    ) {}

    public function index(Request $request): View
    {
        $listings = $this->compare->listings($request);

        return view('compare.index', [
            'listings' => $listings,
            'sections' => ComparePresenter::sections($listings),
        ]);
    }

    public function add(Request $request, Listing $listing): JsonResponse
    {
        abort_unless($listing->status->isPublic() || $listing->status->isInactive(), 404);

        $replaced = $this->compare->add($request, $listing->id);

        return $this->state($request, [
            'message' => __($replaced ? 'messages.compare_replaced' : 'messages.compare_added'),
            'replaced' => $replaced,
        ]);
    }

    public function remove(Request $request, Listing $listing): JsonResponse
    {
        $this->compare->remove($request, $listing->id);

        return $this->state($request);
    }

    public function clear(Request $request): JsonResponse
    {
        $this->compare->clear($request);

        return response()->json(['count' => 0, 'ids' => []]);
    }

    public function show(Request $request): JsonResponse
    {
        return $this->state($request);
    }

    /** @param  array<string, mixed>  $extra */
    private function state(Request $request, array $extra = []): JsonResponse
    {
        $ids = $this->compare->ids($request);

        return response()->json(['count' => count($ids), 'ids' => $ids, ...$extra]);
    }
}
