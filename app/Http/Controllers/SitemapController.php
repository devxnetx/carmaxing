<?php

namespace App\Http\Controllers;

use App\Support\SitemapBuilder;
use Illuminate\Http\Response;
use Illuminate\View\View;

class SitemapController extends Controller
{
    public function xml(SitemapBuilder $builder): Response
    {
        $urls = $builder->xmlUrls();

        return response()->view('sitemap.xml', compact('urls'), 200, [
            'Content-Type' => 'application/xml',
        ]);
    }

    /** Search engines want the full address of the sitemap, and the domain differs per server. */
    public function robots(): Response
    {
        return response("User-agent: *\nAllow: /\n\nSitemap: ".route('sitemap')."\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    public function html(SitemapBuilder $builder): View
    {
        return view('sitemap.html', [
            'sections' => $builder->htmlSections(),
            'xmlUrl' => route('sitemap'),
        ]);
    }
}
