<?php

declare(strict_types=1);

namespace App\Site;

use App\Models\Article;
use App\Models\Experience;
use App\Models\Project;
use Carbon\Carbon;

/**
 * Pages of the public site in all active languages: the sitemap prints them, IndexNow submits them.
 */
final class SitemapEntries
{
    public function __construct(
        private readonly SiteUrls $urls,
        private readonly LastUpdated $lastUpdated,
        private readonly Blog $blog,
    ) {}

    /**
     * @return list<array{alternates: array<string, string>, lastmod: Carbon|null}>
     */
    public function all(): array
    {
        $entries = [];

        // CV page
        $entries[] = [
            'alternates' => $this->urls->alternates(fn (string $code): string => $this->urls->homePath($code)),
            'lastmod' => $this->lastUpdated->date(),
        ];

        $projects = Project::query()->visible()->chronological()->get()->filter(fn (Project $project): bool => $project->hasDetailPage());

        foreach ($projects as $project) {
            $entries[] = [
                'alternates' => $this->urls->alternates(fn (string $code): ?string => $this->urls->projectPath($project, $code)),
                'lastmod' => $project->updated_at,
            ];
        }

        $experiences = Experience::query()->visible()->chronological()
            ->withCount(['projects as visible_projects_count' => fn ($query) => $query->where('is_visible', true)])
            ->get()
            ->filter(fn (Experience $experience): bool => $experience->hasDetailPage());

        foreach ($experiences as $experience) {
            $entries[] = [
                'alternates' => $this->urls->alternates(fn (string $code): ?string => $this->urls->experiencePath($experience, $code)),
                'lastmod' => $experience->updated_at,
            ];
        }

        // Blog: list in the languages that have articles, then each article in the languages it is written in
        $blogAlternates = $this->urls->alternates(fn (string $code): ?string => $this->blog->hasArticles($code) ? $this->urls->blogPath($code) : null);

        if ($blogAlternates !== []) {
            $latest = Article::query()->published()->max('published_at');
            $entries[] = ['alternates' => $blogAlternates, 'lastmod' => $latest !== null ? Carbon::parse((string) $latest) : null];
        }

        foreach (Article::query()->published()->orderByDesc('published_at')->get() as $article) {
            $alternates = $this->urls->alternates(fn (string $code): ?string => $this->urls->articlePath($article, $code));

            if ($alternates !== []) {
                $entries[] = ['alternates' => $alternates, 'lastmod' => $article->updated_at];
            }
        }

        return $entries;
    }

    /**
     * All the page URLs, flattened and without duplicates.
     *
     * @return list<string>
     */
    public function urls(): array
    {
        $urls = [];

        foreach ($this->all() as $entry) {
            foreach ($entry['alternates'] as $url) {
                $urls[] = $url;
            }
        }

        return array_values(array_unique($urls));
    }
}
