<?php

namespace App\Support;

use Illuminate\Http\Request;

class Device
{
    public static function isMobile(?Request $request = null): bool
    {
        $agent = (string) ($request ?? request())->userAgent();

        return preg_match('/Mobile|Android|iPhone|iPod|webOS|BlackBerry|IEMobile|Opera Mini/i', $agent) === 1;
    }
}
