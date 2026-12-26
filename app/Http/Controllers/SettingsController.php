<?php

namespace App\Http\Controllers;

use App\Models\CompanyApiKey;
use App\Rules\BulgarianPhoneLocal;
use App\Support\ActingProfile;
use App\Support\CookieConsent;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(): View
    {
        $user = auth()->user();
        $apiKeys = ActingProfile::canTopUp($user)
            ? $user->company?->apiKeys()->latest()->get() ?? collect()
            : collect();

        $activeApiKey = $apiKeys->first(fn ($key) => $key->is_active);
        $hasActiveApiKey = $activeApiKey !== null;

        return view('settings.index', compact('user', 'activeApiKey', 'hasActiveApiKey'));
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $rules = ['locale' => ['required', 'in:bg,en']];

        // Only private accounts have the phone field in this form.
        if ($user->isPrivate()) {
            $rules['phone'] = ['nullable', 'string', new BulgarianPhoneLocal];
        }

        $data = $request->validate($rules);

        if (array_key_exists('phone', $data)) {
            $data['phone'] = filled($data['phone']) ? PhoneNumber::fromLocalPart($data['phone']) : null;
        }

        $user->update($data);

        if (CookieConsent::fromRequest($request)->allowsFunctional()) {
            cookie()->queue('locale', $data['locale'], 60 * 24 * 365);
        }

        return back()->with('success', __('messages.settings_saved'));
    }

    public function updateTheme(Request $request)
    {
        $data = $request->validate([
            'theme' => ['required', 'in:light,dark'],
        ]);

        $request->user()->update(['theme' => $data['theme']]);

        return response()->json(['theme' => $data['theme']]);
    }

    public function generateApiKey(Request $request)
    {
        $company = $request->user()->company;
        abort_unless(ActingProfile::canTopUp($request->user()) && $company && (int) $company->user_id === (int) $request->user()->id, 403);

        if ($company->apiKeys()->where('is_active', true)->exists()) {
            return back()->with('error', __('messages.api_key_already_exists'));
        }

        $result = CompanyApiKey::generate(__('messages.api_key_default_name'), $company);

        return back()->with([
            'success' => __('messages.api_key_generated'),
            'new_api_key' => $result['plain_key'],
        ]);
    }

    public function revokeApiKey(CompanyApiKey $apiKey)
    {
        abort_unless($apiKey->company->user_id === auth()->id(), 403);
        $apiKey->update(['is_active' => false]);

        return back()->with('success', __('messages.api_key_revoked'));
    }
}
