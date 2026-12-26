<?php

namespace App\Http\Controllers;

use App\Support\CookieConsent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    public function switch(Request $request, string $locale): RedirectResponse
    {
        abort_unless(in_array($locale, ['bg', 'en'], true), 404);

        if ($request->user()) {
            $request->user()->update(['locale' => $locale]);
        }

        // The session comes before the cookie, so it always gets the new choice.
        $request->session()->put('locale', $locale);

        if (CookieConsent::fromRequest($request)->allowsFunctional()) {
            cookie()->queue('locale', $locale, 60 * 24 * 365);
        }

        return back();
    }
}
