<?php

use App\Enums\PublicationType;
use App\Models\Project;
use App\Models\Publication;
use App\Models\Skill;
use Illuminate\Support\Str;

beforeEach(fn () => seedDemo());

/**
 * Positions of the given texts in the page, to check their order.
 *
 * @param  list<string>  $texts
 * @return list<int|false>
 */
function positionsIn(string $html, array $texts): array
{
    return array_map(fn (string $text): int|false => strpos($html, $text), $texts);
}

/**
 * The publications section of the CV page.
 */
function publicationsSection(string $html): string
{
    return (string) Str::match('#<section id="publications".*?</section>#s', $html);
}

it('shows the projects in chronological order without featured ones', function () {
    $html = (string) $this->get('/it-IT')->assertOk()->getContent();

    expect($html)->not->toContain('project-card-featured')
        ->and(positionsIn($html, ['Portale prenotazioni', 'App per i biglietti', 'Nuovo sito accessibile']))
        ->toBe(collect(positionsIn($html, ['Portale prenotazioni', 'App per i biglietti', 'Nuovo sito accessibile']))->sort()->values()->all());
});

it('shows a featured project first, in a full-width card with its label', function () {
    Project::query()->where('title->it-IT', 'Nuovo sito accessibile')->firstOrFail()->update(['is_featured' => true]);

    $html = (string) $this->get('/it-IT')->assertOk()->getContent();
    [$featured, $newest, $older] = positionsIn($html, ['Nuovo sito accessibile', 'Portale prenotazioni', 'App per i biglietti']);

    expect($featured)->toBeLessThan($newest)
        ->and($newest)->toBeLessThan($older)
        ->and(substr_count($html, 'project-card-featured'))->toBe(1)
        ->and($html)->toMatch('#<article class="project-card project-card-featured">\s*<div class="project-body">\s*<p class="featured-label"><span class="tag tag-accent">In evidenza</span></p>\s*<h3 class="project-title">\s*Nuovo sito accessibile\s*</h3>#');

    $this->get('/en-GB')->assertSee('<span class="tag tag-accent">Featured</span>', escape: false);
});

it('shows a featured publication first and highlighted', function () {
    Publication::query()->create([
        'type' => PublicationType::Talk,
        'title' => ['it-IT' => 'Intervento recente', 'en-GB' => 'Recent talk'],
        'published_on' => '2024-05-10',
    ]);

    $html = publicationsSection((string) $this->get('/it-IT')->getContent());
    expect(strpos($html, 'Intervento recente'))->toBeLessThan(strpos($html, 'Interfacce web accessibili'))
        ->and($html)->not->toContain('publication-featured');

    Publication::query()->where('title->it-IT', 'Interfacce web accessibili')->firstOrFail()->update(['is_featured' => true]);

    $html = publicationsSection((string) $this->get('/it-IT')->getContent());
    expect(strpos($html, 'Interfacce web accessibili'))->toBeLessThan(strpos($html, 'Intervento recente'))
        ->and(substr_count($html, 'class="publication publication-featured"'))->toBe(1);
});

it('lists the featured skills as key skills in the profile and in JSON-LD', function () {
    $html = (string) $this->get('/it-IT')->getContent();
    $person = collect(jsonLdNodes($html))->firstWhere('@type', 'Person');

    expect($html)->toMatch('#<section id="about".*<h3 class="key-skills-title">Competenze chiave</h3>\s*<ul class="skill-list">\s*<li>Sviluppo web</li>\s*<li>Accessibilità</li>\s*</ul>.*</section>#s')
        ->and($person['knowsAbout'])->toBe(['Sviluppo web', 'Accessibilità']);

    Skill::query()->get()->each->update(['is_featured' => false]);

    expect((string) $this->get('/it-IT')->getContent())->not->toContain('key-skills');
});
