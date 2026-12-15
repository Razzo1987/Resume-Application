<?php

use App\Models\Project;
use App\Site\IndexNow;
use App\Site\SitemapEntries;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => seedDemo());

function enableIndexNow(): string
{
    app(Settings::class)->set('indexnow.enabled', true);

    return app(IndexNow::class)->ensureKey();
}

it('serves the key file only when the service is on', function () {
    $this->get('/'.str_repeat('a', 32).'.txt')->assertNotFound();

    $key = enableIndexNow();

    $this->get("/{$key}.txt")->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->assertSee($key);
    $this->get('/'.str_repeat('0', 32).'.txt')->assertNotFound();
    $this->get('/robots.txt')->assertOk();
});

it('queues the pages a content change touches', function () {
    enableIndexNow();

    Project::query()->firstOrFail()->touch();

    $pending = app(IndexNow::class)->pending();

    expect($pending)->toContain('http://localhost/it-IT')
        ->toContain('http://localhost/en-GB')
        ->toContain('http://localhost/it-IT/progetti/portale-prenotazioni')
        ->toContain('http://localhost/en-GB/projects/booking-portal');
});

it('queues nothing while the service is off', function () {
    Project::query()->firstOrFail()->touch();

    expect(app(IndexNow::class)->pending())->toBe([]);
});

it('queues the old address too when a slug changes', function () {
    enableIndexNow();

    $project = Project::query()->firstOrFail();
    $project->slug = ['it-IT' => 'nuovo-indirizzo'] + (array) $project->slug;
    $project->save();

    expect(app(IndexNow::class)->pending())
        ->toContain('http://localhost/it-IT/progetti/portale-prenotazioni')
        ->toContain('http://localhost/it-IT/progetti/nuovo-indirizzo');
});

it('sends the queue in one request and empties it', function () {
    Http::fake([IndexNow::ENDPOINT => Http::response('', 200)]);
    $key = enableIndexNow();

    Project::query()->firstOrFail()->touch();
    $queued = app(IndexNow::class)->pending();

    $result = app(IndexNow::class)->flush();

    expect($result)->toBe('sent '.count($queued));
    expect(app(IndexNow::class)->pending())->toBe([]);

    Http::assertSent(function ($request) use ($key, $queued): bool {
        $body = $request->data();

        return $request->url() === IndexNow::ENDPOINT
            && $body['host'] === 'localhost'
            && $body['key'] === $key
            && $body['keyLocation'] === "http://localhost/{$key}.txt"
            && $body['urlList'] === $queued;
    });
});

it('keeps the queue when the request fails', function () {
    Http::fake([IndexNow::ENDPOINT => Http::response('', 500)]);
    enableIndexNow();

    Project::query()->firstOrFail()->touch();
    $queued = app(IndexNow::class)->pending();

    expect(fn () => app(IndexNow::class)->flush())->toThrow(Exception::class);
    expect(app(IndexNow::class)->pending())->toBe($queued);
});

it('skips addresses of other hosts', function () {
    enableIndexNow();

    app(IndexNow::class)->queue(['https://other.example/page']);

    expect(app(IndexNow::class)->flush())->toBe('nothing to send');
});

it('submits every page of the sitemap at once', function () {
    Http::fake([IndexNow::ENDPOINT => Http::response('', 200)]);
    enableIndexNow();

    $all = app(SitemapEntries::class)->urls();
    $result = app(IndexNow::class)->submitAll(app(SitemapEntries::class));

    expect($result)->toBe('sent '.count($all));
    Http::assertSent(fn ($request): bool => $request->data()['urlList'] === $all);
});
