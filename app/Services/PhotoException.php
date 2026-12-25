<?php

namespace App\Services;

use RuntimeException;

class PhotoException extends RuntimeException
{
    public function __construct(public readonly string $translationKey)
    {
        parent::__construct($translationKey);
    }
}
