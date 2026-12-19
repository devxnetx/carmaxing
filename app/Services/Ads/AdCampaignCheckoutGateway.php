<?php

namespace App\Services\Ads;

use App\Models\AdCampaign;

interface AdCampaignCheckoutGateway
{
    /** @return array{id: string, url: string} */
    public function createSession(AdCampaign $campaign, string $successUrl, string $cancelUrl): array;

    /** @return array{id: string, payment_status: string, payment_intent: ?string} */
    public function retrieve(string $sessionId): array;
}
