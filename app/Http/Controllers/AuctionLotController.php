<?php

namespace App\Http\Controllers;

use App\Models\AuctionLot;
use App\Services\AuctionLotSearchService;
use Illuminate\View\View;

class AuctionLotController extends Controller
{
    public function __invoke(AuctionLot $lot, AuctionLotSearchService $search): View
    {
        $lot->load(['brand', 'model.parent']);

        return view('search.import', [
            'lot' => $lot,
            'open' => $lot->isOpen(),
            'similar' => $search->similar($lot),
        ]);
    }
}
