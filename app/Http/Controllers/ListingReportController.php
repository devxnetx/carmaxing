<?php

namespace App\Http\Controllers;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\ListingReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ListingReportController extends Controller
{
    public function store(Request $request, Listing $listing): RedirectResponse
    {
        abort_unless($listing->status === ListingStatus::Published, 404);

        $data = $request->validate([
            'reason' => ['required', 'in:scam,wrong_info,duplicate,other'],
            'details' => ['nullable', 'string', 'max:2000'],
        ]);

        $saved = ListingReport::fileOnce(
            $listing,
            $request->user()?->id,
            $request->ip(),
            $data['reason'],
            $data['details'] ?? null,
        );

        if (! $saved) {
            return back()->withErrors(['reason' => __('messages.report_already_sent')]);
        }

        return back()->with('success', __('messages.report_submitted'));
    }
}
