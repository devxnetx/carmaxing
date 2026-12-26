<?php

namespace App\Support\AppApi;

/** What the installed version of the phone app can show. It says so in a header. */
class AppFeatures
{
    public const PARTS_HEADER = 'X-App-Parts';

    public static function knowsParts(): bool
    {
        return request()->headers->get(self::PARTS_HEADER) === '1';
    }
}
