<?php

namespace App\Services;

use Illuminate\Http\Request;

class Attribution
{
    /**
     * Keep the first visit's campaign tags until the account is created.
     */
    public function capture(Request $request): void
    {
        if (! $request->hasSession() || $request->session()->has('acquisition')) {
            return;
        }

        $packed = $this->pack(
            $request->query('utm_source'),
            $request->query('utm_medium'),
            $request->query('utm_campaign'),
        );

        if ($packed === []) {
            return;
        }

        $request->session()->put('acquisition', [
            'source' => $packed['utm_source'] ?? null,
            'medium' => $packed['utm_medium'] ?? null,
            'campaign' => $packed['utm_campaign'] ?? null,
        ]);
    }

    /**
     * @return array{utm_source?: string, utm_medium?: string, utm_campaign?: string}
     */
    public function columns(?Request $request = null): array
    {
        $request ??= request();
        $fromInput = $this->pack(
            $request->input('utm_source'),
            $request->input('utm_medium'),
            $request->input('utm_campaign'),
        );

        if ($fromInput !== []) {
            return $fromInput;
        }

        if (! $request->hasSession()) {
            return [];
        }

        $stored = $request->session()->get('acquisition');

        if (! is_array($stored)) {
            return [];
        }

        return $this->pack($stored['source'] ?? null, $stored['medium'] ?? null, $stored['campaign'] ?? null);
    }

    /**
     * @return array{utm_source?: string, utm_medium?: string, utm_campaign?: string}
     */
    private function pack(mixed $source, mixed $medium, mixed $campaign): array
    {
        $packed = [];

        foreach (['utm_source' => $source, 'utm_medium' => $medium, 'utm_campaign' => $campaign] as $key => $value) {
            $clean = $this->clean($value);

            if ($clean !== null) {
                $packed[$key] = $clean;
            }
        }

        return $packed;
    }

    private function clean(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim(strip_tags($value));
        $value = preg_replace('/[^\p{L}\p{N} ._+\-]/u', '', $value) ?? '';
        $value = mb_substr(trim($value), 0, 100);

        return $value === '' ? null : $value;
    }
}
