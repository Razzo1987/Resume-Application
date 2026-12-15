<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Site\SitemapEntries;
use App\Support\Languages\Locales;
use Illuminate\Http\Response;

/**
 * sitemap.xml: CV and dedicated pages in all active languages, with the alternate versions (hreflang).
 */
class SitemapController extends Controller
{
    public function __invoke(SitemapEntries $entries, Locales $locales): Response
    {
        $xml = view('sitemap', ['entries' => $entries->all(), 'default' => $locales->default()])->render();

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
