<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Ads\AdPricing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdPricingController extends Controller
{
    public function __construct(private AdPricing $pricing) {}

    public function edit(): View
    {
        return view('admin.campaign-prices', [
            'cpm' => number_format($this->pricing->cpmCents() / 100, 2, '.', ''),
            'step' => $this->pricing->discountStepPercent(),
            'quotes' => $this->pricing->quotes(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'cpm' => ['required', 'numeric', 'min:0.5', 'max:1000'],
            'discount_step' => ['required', 'integer', 'min:0', 'max:30'],
        ]);

        $this->pricing->set((int) round(((float) $data['cpm']) * 100), (int) $data['discount_step']);

        return redirect()->route('admin.campaign-prices.edit')->with('success', __('ads.prices_saved'));
    }
}
