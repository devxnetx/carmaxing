<?php

namespace App\Http\Controllers;

use App\Services\OnboardingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    public function show(): View|RedirectResponse
    {
        if (! auth()->user()->needsOnboarding()) {
            return redirect()->route('dashboard');
        }

        return view('onboarding.wizard');
    }

    public function store(Request $request, OnboardingService $onboarding): RedirectResponse
    {
        $onboarding->complete($request->user(), $request->all());

        return redirect()->route('dashboard')->with('success', __('messages.onboarding_complete'));
    }
}
