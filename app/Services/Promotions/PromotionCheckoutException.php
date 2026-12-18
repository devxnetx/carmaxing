<?php

namespace App\Services\Promotions;

use RuntimeException;

class PromotionCheckoutException extends RuntimeException
{
    public function __construct(public readonly string $translationKey)
    {
        parent::__construct($translationKey);
    }
}
