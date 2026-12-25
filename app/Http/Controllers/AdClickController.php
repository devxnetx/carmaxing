<?php

namespace App\Http\Controllers;

use App\Models\AdCampaign;
use App\Support\AdVisitor;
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
        $visitor = app(AdVisitor::class);

        if (
            ($viewer === null || (int) $viewer !== (int) $campaign->user_id)
            && $campaign->acceptsClick()
            && $visitor->shouldCount((string) $campaign->id, 'click')
        ) {
            $campaign->increment('clicks');
            $visitor->remember((string) $campaign->id, 'click');
        }

        return redirect()->away($link);
    }
}
