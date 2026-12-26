<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

/**
 * The only way a seller's number leaves the server. Pages and the app API say that there is
 * a number, and the number itself comes after a click, limited by throttle:phone-taps.
 */
class PhoneReveal
{
    public static function response(?string $phone): JsonResponse
    {
        abort_if(blank($phone), 404);

        return response()
            ->json(['data' => [
                'phone' => preg_replace('/[^\d+]/', '', $phone),
                'display' => PhoneNumber::formatForDisplay($phone) ?: $phone,
            ]])
            ->header('Cache-Control', 'no-store, private');
    }
}
