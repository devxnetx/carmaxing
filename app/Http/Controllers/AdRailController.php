<?php

namespace App\Http\Controllers;

use App\Support\AdSpot;
use App\Support\Device;
use Illuminate\Http\Response;

class AdRailController extends Controller
{
    public function show(string $spot): Response
    {
        $adSpot = AdSpot::tryFrom($spot);

        if ($adSpot === null || ! $adSpot->isRail() || Device::isMobile()) {
            return $this->empty();
        }

        $html = trim(view('ads.rail', ['spot' => $adSpot])->render());

        if ($html === '') {
            return $this->empty();
        }

        return response($html, 200, [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }

    private function empty(): Response
    {
        return response('', 204, [
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
