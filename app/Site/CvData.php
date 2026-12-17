<?php

declare(strict_types=1);

namespace App\Site;

use App\Enums\PageSectionKey;
use App\Models\Article;
use App\Models\Certification;
use App\Models\Education;
use App\Models\Experience;
use App\Models\Highlight;
use App\Models\Interest;
use App\Models\LanguageSkill;
use App\Models\PageSection;
use App\Models\Profile;
use App\Models\Project;
use App\Models\Publication;
use App\Models\Skill;
use App\Models\SocialLink;
use App\Site\Content\RichText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection as BaseCollection;

/**
 * CV content for the current request, loaded only once and only when needed
 * (with the relations already included, to avoid repeated queries).
 */
final class CvData
{
    /** @var array<string, mixed> */
    private array $memo = [];

    public function __construct(
        private readonly RichText $richText,
        private readonly Blog $blog,
    ) {}

    public function profile(): Profile
    {
        return $this->remember('profile', fn (): Profile => Profile::current());
    }

    /**
     * @return Collection<int, SocialLink>
     */
    public function socials(): Collection
    {
        return $this->remember('socials', fn (): Collection => SocialLink::query()->visible()->ordered()->get());
    }

    /**
     * Enabled, non-empty sections, in the order chosen in the admin.
     *
     * @return BaseCollection<int, PageSection>
     */
    public function sections(): BaseCollection
    {
        return $this->remember('sections', function (): BaseCollection {
            $sections = PageSection::query()->enabled()->ordered()->get();

            if (PageSection::query()->count() === 0) {
                PageSection::ensureDefaults();
                $sections = PageSection::query()->enabled()->ordered()->get();
            }

            return $sections->filter(fn (PageSection $section): bool => $this->hasContent($section->key))->values();
        });
    }

    /**
     * Menu items: enabled, non-empty sections marked "nel menu".
     *
     * The blog has a single item, which links to its page: the "Ultimi articoli" section controls it (in the menu
     * or not, position, title), even when the section is not shown in the CV, as long as there are articles in
     * this language.
     *
     * @return BaseCollection<int, PageSection>
     */
    public function menu(): BaseCollection
    {
        return $this->remember('menu', function (): BaseCollection {
            $items = $this->sections()->filter(fn (PageSection $section): bool => $section->in_menu && $section->key !== PageSectionKey::LatestArticles);
            $blog = $this->allSections()->get(PageSectionKey::LatestArticles->value);

            if ($blog instanceof PageSection && $blog->in_menu && $this->hasContent(PageSectionKey::LatestArticles)) {
                $items->push($blog);
            }

            return $items->sortBy(fn (PageSection $section): array => [$section->sort_order, $section->id])->values();
        });
    }

    /**
     * Title of a section: the one customized in the admin or the one from the language pack.
     */
    public function sectionTitle(PageSectionKey $key): string
    {
        $section = $this->allSections()->get($key->value);

        return $section instanceof PageSection ? $section->displayTitle() : (string) __($key->siteStringKey());
    }

    /**
     * All sections, including disabled ones, by key.
     *
     * @return Collection<string, PageSection>
     */
    private function allSections(): Collection
    {
        return $this->remember('allSections', fn (): Collection => PageSection::query()->get()->keyBy(fn (PageSection $section): string => $section->key->value));
    }

    public function hasContent(PageSectionKey $key): bool
    {
        return match ($key) {
            PageSectionKey::About => $this->richText->hasText($this->profile()->t('bio'))
                || filled($this->profile()->email)
                || filled($this->profile()->phone)
                || filled($this->profile()->t('location')),
            PageSectionKey::Highlights => $this->highlights()->isNotEmpty(),
            PageSectionKey::Experience => $this->experiences()->isNotEmpty(),
            PageSectionKey::Volunteering => $this->volunteering()->isNotEmpty(),
            PageSectionKey::Projects => $this->projects()->isNotEmpty(),
            PageSectionKey::Education => $this->educations()->isNotEmpty(),
            PageSectionKey::Certifications => $this->certifications()->isNotEmpty(),
            PageSectionKey::Languages => $this->languageSkills()->isNotEmpty(),
            PageSectionKey::Publications => $this->publications()->isNotEmpty(),
            PageSectionKey::Interests => $this->interests()->isNotEmpty(),
            PageSectionKey::LatestArticles => $this->latestArticles()->isNotEmpty(),
        };
    }

    /**
     * Key figures with a value that can be computed.
     *
     * @return BaseCollection<int, Highlight>
     */
    public function highlights(): BaseCollection
    {
        return $this->remember('highlights', fn (): BaseCollection => Highlight::query()->visible()->ordered()->get()
            ->filter(fn (Highlight $highlight): bool => $highlight->resolvedValue() !== null)
            ->values());
    }

    /**
     * @return Collection<int, Experience>
     */
    public function experiences(): Collection
    {
        return $this->remember('experiences', fn (): Collection => $this->experienceQuery()->work()->get());
    }

    /**
     * @return Collection<int, Experience>
     */
    public function volunteering(): Collection
    {
        return $this->remember('volunteering', fn (): Collection => $this->experienceQuery()->volunteering()->get());
    }

    /**
     * Projects: the featured ones first, then the others, each group in chronological order.
     *
     * @return Collection<int, Project>
     */
    public function projects(): Collection
    {
        return $this->remember('projects', fn (): Collection => Project::query()
            ->visible()
            ->orderByDesc('is_featured')
            ->chronological()
            ->with(['client', 'experience.organization', 'skills' => fn (BelongsToMany $query) => self::skillsWithCategory($query)])
            ->get());
    }

    /**
     * @return Collection<int, Education>
     */
    public function educations(): Collection
    {
        return $this->remember('educations', fn (): Collection => Education::query()->visible()->chronological()->with('organization')->get());
    }

    /**
     * @return Collection<int, Certification>
     */
    public function certifications(): Collection
    {
        return $this->remember('certifications', fn (): Collection => Certification::query()->visible()->latestFirst()->with('organization')->get());
    }

    /**
     * Known languages: native languages first.
     *
     * @return Collection<int, LanguageSkill>
     */
    public function languageSkills(): Collection
    {
        return $this->remember('languageSkills', fn (): Collection => LanguageSkill::query()
            ->visible()
            ->orderByDesc('is_native')
            ->ordered()
            ->with('certification')
            ->get());
    }

    /**
     * Publications: the featured ones first, then the others, each group from the latest.
     *
     * @return Collection<int, Publication>
     */
    public function publications(): Collection
    {
        return $this->remember('publications', fn (): Collection => Publication::query()->visible()->orderByDesc('is_featured')->latestFirst()->get());
    }

    /**
     * Featured skills ("Key skills" in the profile, knowsAbout in JSON-LD).
     *
     * @return Collection<int, Skill>
     */
    public function keySkills(): Collection
    {
        return $this->remember('keySkills', fn (): Collection => Skill::query()->where('is_featured', true)->ordered()->get());
    }

    /**
     * @return Collection<int, Interest>
     */
    public function interests(): Collection
    {
        return $this->remember('interests', fn (): Collection => Interest::query()->visible()->ordered()->get());
    }

    /**
     * Latest blog articles written in the page language.
     *
     * @return Collection<int, Article>
     */
    public function latestArticles(): Collection
    {
        return $this->remember('latestArticles', fn (): Collection => $this->blog->latest(app()->getLocale()));
    }

    /**
     * Current work experiences (for "worksFor" in the structured data).
     *
     * @return Collection<int, Experience>
     */
    public function currentWork(): Collection
    {
        return $this->experiences()->filter(fn (Experience $experience): bool => $experience->end_date === null)->values();
    }

    /**
     * @return Builder<Experience>
     */
    private function experienceQuery(): Builder
    {
        return Experience::query()
            ->visible()
            ->chronological()
            ->with(['organization', 'skills' => fn (BelongsToMany $query) => self::skillsWithCategory($query)])
            ->withCount(['projects as visible_projects_count' => fn (Builder $query): Builder => $query->where('is_visible', true)]);
    }

    /**
     * Skills with their category, in the order chosen in the admin.
     *
     * @template TParent of Model
     *
     * @param  BelongsToMany<Skill, TParent>  $query
     */
    private static function skillsWithCategory(BelongsToMany $query): void
    {
        $query->with('category')->orderBy('skills.sort_order')->orderBy('skills.id');
    }

    /**
     * @template T
     *
     * @param  callable(): T  $resolver
     * @return T
     */
    private function remember(string $key, callable $resolver): mixed
    {
        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = $resolver();
        }

        /** @var T */
        return $this->memo[$key];
    }
}
