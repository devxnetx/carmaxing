<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Turns mileage written as 180.000, 180,000 or 180 000 into 180000 before it is validated. */
class Mileage
{
    public static function prepare(Request $request): void
    {
        if (! $request->exists('mileage')) {
            return;
        }

        $value = $request->input('mileage');

        if ($value === null || $value === '') {
            return;
        }

        if (is_int($value) || (is_float($value) && is_finite($value))) {
            if ($value > 9999999) {
                $request->merge(['mileage' => '10000000']);

                return;
            }

            if ($value < 0) {
                return;
            }

            $request->merge(['mileage' => (int) round($value)]);

            return;
        }

        if (! is_string($value)) {
            return;
        }

        $cleaned = str_replace(["\u{00A0}", "\u{202F}", ' '], '', trim($value));

        if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $cleaned) === 1) {
            $cleaned = str_replace([',', '.'], '', $cleaned);
        }

        // Longer than the column allows stays text, so the size check can refuse it.
        $request->merge(['mileage' => ctype_digit($cleaned) && strlen($cleaned) < 10 ? (int) $cleaned : $cleaned]);
    }
}
