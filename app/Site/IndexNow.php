<?php

declare(strict_types=1);

namespace App\Site;

use App\Models\Article;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * IndexNow (https://www.indexnow.org): tells the search engines which public URLs changed, so they recrawl
 * them without waiting for the next scheduled visit. Content changes queue their URLs here (a JSON file,
 * like the cron state), and the "indexnow" cron job sends the queue in one request: editing sessions produce
 * many saves in a few minutes, and the protocol asks not to ping each one. A failed request keeps the queue,
 * so the next run retries. Nothing is sent outside production, when the toggle is off, or for URLs of other
 * hosts (the API rejects them).
 */
final class IndexNow
{
    public const string ENDPOINT = 'https://api.indexnow.org/indexnow';

    private const string QUEUE_FILE = 'indexnow-queue.json';

    private const int BATCH = 10000;

    public function __construct(
        private readonly Settings $settings,
        private readonly SiteUrls $urls,
    ) {}

    public function enabled(): bool
    {
        return $this->settings->bool('indexnow.enabled')
            && $this->key() !== null
            && (app()->environment('production') || app()->runningUnitTests());
    }

    public function key(): ?string
    {
        $key = $this->settings->get('indexnow.key');

        return is_string($key) && $key !== '' ? $key : null;
    }

    /**
     * The key, generated on first use (when the toggle is turned on).
     */
    public function ensureKey(): string
    {
        $key = $this->key();

        if ($key === null) {
            $key = bin2hex(random_bytes(16));
            $this->settings->set('indexnow.key', $key);
        }

        return $key;
    }

    public function keyFileUrl(): ?string
    {
        $key = $this->key();

        return $key !== null ? url('/'.$key.'.txt') : null;
    }

    /**
     * Queues the public URLs that a changed content item can affect: its dedicated page in every language
     * (also when it was deleted or hidden: the ping makes the engines recrawl and drop it), the CV page
     * (the lists live there) and, for articles, the blog index.
     */
    public function queueFor(Model $model): void
    {
        $paths = fn (callable $path): array => array_values($this->urls->alternates($path));

        $urls = $paths(fn (string $code): string => $this->urls->homePath($code));
        $urls = [...$urls, ...$paths(fn (string $code): ?string => $this->urls->pathFor($model, $code))];

        if ($model instanceof Article) {
            $urls = [...$urls, ...$paths(fn (string $code): string => $this->urls->blogPath($code))];
        }

        $this->queue($urls);
    }

    /**
     * Queues the CV page in every language (reordered sections, changed settings).
     */
    public function queueHome(): void
    {
        $this->queue(array_values($this->urls->alternates(fn (string $code): string => $this->urls->homePath($code))));
    }

    /**
     * @param  list<string>  $urls
     */
    public function queue(array $urls): void
    {
        if (! $this->enabled() || $urls === []) {
            return;
        }

        $pending = array_values(array_unique([...$this->pending(), ...$urls]));

        Storage::disk('local')->put(self::QUEUE_FILE, (string) json_encode($pending, JSON_UNESCAPED_SLASHES));
    }

    /**
     * Sends the queued URLs (cron job). On failure the queue is kept and the next run retries.
     */
    public function flush(): string
    {
        if (! $this->enabled()) {
            return 'off';
        }

        $host = (string) parse_url((string) url('/'), PHP_URL_HOST);
        $urls = array_values(array_filter($this->pending(), fn (string $url): bool => parse_url($url, PHP_URL_HOST) === $host));

        if ($urls === []) {
            return 'nothing to send';
        }

        foreach (array_chunk($urls, self::BATCH) as $batch) {
            Http::timeout(10)->connectTimeout(5)->post(self::ENDPOINT, [
                'host' => $host,
                'key' => $this->key(),
                'keyLocation' => $this->keyFileUrl(),
                'urlList' => $batch,
            ])->throw();
        }

        Storage::disk('local')->delete(self::QUEUE_FILE);

        return 'sent '.count($urls);
    }

    /**
     * Queues every page of the sitemap and sends at once (button in the settings, for the first submission).
     */
    public function submitAll(SitemapEntries $entries): string
    {
        $this->queue($entries->urls());

        return $this->flush();
    }

    /**
     * @return list<string>
     */
    public function pending(): array
    {
        $raw = Storage::disk('local')->get(self::QUEUE_FILE);
        $urls = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($urls) ? array_values(array_filter($urls, is_string(...))) : [];
    }
}
