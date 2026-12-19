<?php

namespace App\Services\Ads;

use App\Support\AdSpot;

class AdSense
{
    public function client(): ?string
    {
        return self::publisher(config('services.adsense.client'));
    }

    /**
     * One manual unit per exact size. The same slot is reused on every page.
     *
     * @return array{client: string, slot: string, width: int, height: int}|null
     */
    public function unit(AdSpot $spot, bool $mobile): ?array
    {
        $client = $this->client();

        if ($client === null) {
            return null;
        }

        if ($mobile && ! $spot->hasMobile()) {
            return null;
        }

        $width = $mobile ? $spot->mobileWidth() : $spot->desktopWidth();
        $height = $mobile ? $spot->mobileHeight() : $spot->desktopHeight();
        $slot = config('services.adsense.slots.'.$width.'x'.$height);
        $slot = is_string($slot) && preg_match('/^\d+$/', $slot) === 1 ? $slot : null;

        if ($slot === null) {
            return null;
        }

        return [
            'client' => $client,
            'slot' => $slot,
            'width' => $width,
            'height' => $height,
        ];
    }

    public static function publisher(mixed $client): ?string
    {
        if (! is_string($client) || preg_match('/^ca-pub-\d+$/', $client) !== 1) {
            return null;
        }

        return $client;
    }
}
