<?php

namespace App\Http\Controllers;

use App\Services\Emails\EmailPreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function index(): View
    {
        return view('subscriptions.index', [
            'user' => auth()->user(),
            'rows' => EmailPreferences::rows(),
        ]);
    }

    public function update(Request $request, EmailPreferences $preferences): JsonResponse
    {
        $validated = $request->validate([
            'key' => ['required', Rule::in(EmailPreferences::COLUMNS)],
            'enabled' => ['required', 'boolean'],
        ]);

        $user = $request->user();
        $preferences->set($user, EmailPreferences::kindOf($validated['key']), $request->boolean('enabled'), 'website');

        return response()->json([
            'ok' => true,
            'key' => $validated['key'],
            'enabled' => (bool) $user->{$validated['key']},
            'has_any_subscription' => $user->fresh()->hasAnySubscription(),
        ]);
    }

    public function dismissPrompt(Request $request): JsonResponse
    {
        $request->user()->update([
            'subscription_prompted_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }
}
