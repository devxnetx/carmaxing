<?php

namespace App\Services\Ads;

use RuntimeException;

class AdCampaignCheckoutException extends RuntimeException
{
    public function __construct(public string $translationKey)
    {
        parent::__construct($translationKey);
    }
}
