<?php

namespace App\Http\Controllers;

use App\Models\AdCampaign;
use Illuminate\Http\RedirectResponse;

class AdClickController extends Controller
{
    public function __invoke(AdCampaign $campaign): RedirectResponse
    {
        $link = (string) $campaign->link;
        $parts = parse_url($link);
        $scheme = strtolower((string) (is_array($parts) ? ($parts['scheme'] ?? '') : ''));
        $host = is_array($parts) ? (string) ($parts['host'] ?? '') : '';

        abort_unless(in_array($scheme, ['http', 'https'], true) && $host !== '', 404);

        $viewer = auth()->id();

        if ($viewer === null || (int) $viewer !== (int) $campaign->user_id) {
            $campaign->increment('clicks');
        }

        return redirect()->away($link);
    }
}
