<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PlatformSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function __construct(
        private PlatformSettings $settings,
    ) {}

    public function index(): View
    {
        return view('admin.settings.index', [
            'tendersEnabled' => $this->settings->tendersEnabled(),
            'leasingRate' => $this->settings->leasingAnnualRate(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        if (is_string($request->input('leasing_annual_rate'))) {
            $request->merge(['leasing_annual_rate' => str_replace(',', '.', trim($request->input('leasing_annual_rate')))]);
        }

        $data = $request->validate([
            'tenders_enabled' => ['nullable', 'boolean'],
            'leasing_annual_rate' => ['sometimes', 'required', 'numeric', 'min:0', 'max:'.config('leasing.max_annual_rate')],
        ], attributes: ['leasing_annual_rate' => __('admin.leasing_rate')]);

        if (isset($data['leasing_annual_rate'])) {
            $this->settings->setLeasingAnnualRate((float) $data['leasing_annual_rate']);
        }

        $this->settings->setTendersEnabled($request->boolean('tenders_enabled'));

        return redirect()
            ->route('admin.settings.index')
            ->with('success', __('admin.settings_saved'));
    }
}
