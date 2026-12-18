<?php

namespace App\Services\Promotions;

use App\Models\ListingPromotion;

interface PromotionCheckoutGateway
{
    /**
     * @return array{id: string, url: string}
     */
    public function createSession(ListingPromotion $promotion, string $successUrl, string $cancelUrl): array;

    /**
     * @return array{id: string, payment_status: string, payment_intent: ?string}
     */
    public function retrieve(string $sessionId): array;
}
