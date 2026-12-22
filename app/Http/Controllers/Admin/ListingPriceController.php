<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ListingLifecycle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ListingPriceController extends Controller
{
    public function __construct(private ListingLifecycle $lifecycle) {}

    public function edit(): View
    {
        return view('admin.listing-prices', [
            'bump' => number_format($this->lifecycle->bumpPriceCents() / 100, 2, '.', ''),
            'renewal' => number_format($this->lifecycle->renewalPriceCents() / 100, 2, '.', ''),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bump' => ['required', 'numeric', 'min:0.5', 'max:100'],
            'renewal' => ['required', 'numeric', 'min:0.5', 'max:100'],
        ]);

        $this->lifecycle->setPrices(
            (int) round(((float) $data['bump']) * 100),
            (int) round(((float) $data['renewal']) * 100),
        );

        return redirect()->route('admin.listing-prices.edit')->with('success', __('messages.listing_prices_saved'));
    }
}
