<?php

namespace App\Http\Middleware;

use App\Services\Attribution;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CaptureAttribution
{
    public function __construct(private Attribution $attribution) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET')) {
            $this->attribution->capture($request);
        }

        return $next($request);
    }
}
