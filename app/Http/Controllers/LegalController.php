<?php

namespace App\Http\Controllers;

use App\Services\Ads\AdSense;
use Illuminate\View\View;

class LegalController extends Controller
{
    public function privacy(): View
    {
        return view('legal.show', [
            'page' => 'privacy',
            'title' => __('legal.privacy.title'),
            'sections' => __('legal.privacy.sections'),
            'updated' => __('legal.privacy.updated'),
        ]);
    }

    public function terms(): View
    {
        return view('legal.show', [
            'page' => 'terms',
            'title' => __('legal.terms.title'),
            'sections' => __('legal.terms.sections'),
            'updated' => __('legal.terms.updated'),
        ]);
    }

    public function cookies(): View
    {
        return view('legal.cookies', [
            'title' => __('legal.cookies.title'),
            'updated' => __('legal.cookies.updated'),
            'intro' => __('legal.cookies.intro'),
            'categories' => __('legal.cookies.categories'),
            'inventory' => $this->cookieInventory(),
        ]);
    }

    /** @return array<int, array<string, string>> */
    private function cookieInventory(): array
    {
        $inventory = config('cookies.inventory', []);

        if (app(AdSense::class)->client()) {
            $inventory[] = [
                'name' => 'Google AdSense',
                'category' => 'marketing',
                'provider' => 'Google',
                'purpose_key' => 'cookie_inventory_adsense_purpose',
                'duration_key' => 'cookie_inventory_adsense_duration',
            ];
        }

        return $inventory;
    }
}
