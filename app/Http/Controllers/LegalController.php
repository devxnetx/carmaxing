<?php

namespace App\Http\Controllers;

use App\Services\Ads\AdSense;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LegalController extends Controller
{
    public function privacy(Request $request): View
    {
        $this->useRequestedLanguage($request);

        return view('legal.show', [
            'page' => 'privacy',
            'title' => __('legal.privacy.title'),
            'sections' => __('legal.privacy.sections'),
            'updated' => __('legal.privacy.updated'),
        ]);
    }

    public function terms(Request $request): View
    {
        $this->useRequestedLanguage($request);

        return view('legal.show', [
            'page' => 'terms',
            'title' => __('legal.terms.title'),
            'sections' => __('legal.terms.sections'),
            'updated' => __('legal.terms.updated'),
        ]);
    }

    public function cookies(Request $request): View
    {
        $this->useRequestedLanguage($request);

        return view('legal.cookies', [
            'title' => __('legal.cookies.title'),
            'updated' => __('legal.cookies.updated'),
            'intro' => __('legal.cookies.intro'),
            'categories' => __('legal.cookies.categories'),
            'inventory' => $this->cookieInventory(),
            'sessionHours' => max(1, (int) round(config('session.lifetime') / 60)),
        ]);
    }

    /** The phone app opens these pages with ?lang=, because its browser doesn't know the app's language. */
    private function useRequestedLanguage(Request $request): void
    {
        if (in_array($request->query('lang'), ['bg', 'en'], true)) {
            app()->setLocale($request->query('lang'));
        }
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
