<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Site\IndexNow;
use Illuminate\Http\Response;

/**
 * /{key}.txt: the IndexNow key file, how the protocol verifies that the submissions come from the site owner.
 */
class IndexNowKeyController extends Controller
{
    public function __invoke(IndexNow $indexNow, string $key): Response
    {
        return $indexNow->enabled() && $key === $indexNow->key()
            ? response($key, 200, ['Content-Type' => 'text/plain; charset=UTF-8'])
            : response('', 404, ['Content-Type' => 'text/plain']);
    }
}
