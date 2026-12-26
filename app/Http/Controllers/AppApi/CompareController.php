<?php

namespace App\Http\Controllers\AppApi;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Services\CompareService;
use App\Support\AppApi\PublicUrl;
use App\Support\ComparePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompareController extends Controller
{
    /** The app keeps the picked cars on the phone and asks for the table with ?ids=1,2,3. */
    public function __invoke(Request $request, CompareService $compare): JsonResponse
    {
        $ids = array_values(array_filter(array_map('intval', is_string($ids = $request->query('ids')) ? explode(',', $ids) : [])));
        $listings = $compare->find($ids);

        return response()->json([
            'data' => [
                'cars' => $listings->map(fn (Listing $listing) => [
                    'id' => $listing->id,
                    'title' => $listing->vehicleName(),
                    'ad_name' => $listing->ad_name,
                    'image_url' => PublicUrl::storage($listing->images->first()?->url('medium')),
                    // The app has no page for a car that is gone, so it opens this one.
                    'url' => route('listings.show', $listing),
                    'unavailable' => ComparePresenter::unavailableLabel($listing),
                ])->all(),
                'sections' => ComparePresenter::sections($listings),
            ],
        ]);
    }
}
