<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Site\Media\SiteIcon;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * /favicon.ico (requested by some browsers and crawlers even without <link rel="icon">): serves the site icon
 * as a real .ico file, or responds 404 without a page (no wasted work). Served directly, not as a redirect to
 * the PNG: Bing tends not to show favicons it cannot read from the root.
 */
class FaviconController extends Controller
{
    public function __invoke(SiteIcon $icon): BinaryFileResponse|Response
    {
        $file = $icon->icoFile();

        return $file !== null
            ? response()->file($file, ['Content-Type' => 'image/x-icon', 'Cache-Control' => 'public, max-age=86400'])
            : response('', 404, ['Content-Type' => 'text/plain']);
    }
}
