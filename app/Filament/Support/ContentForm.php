<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Site\SiteUrls;
use App\Support\Languages\Locales;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/**
 * Common layout of the content forms (projects, experience, education, publications, certifications, articles), so
 * that every form reads the same way:
 *
 *   main column                                   side column
 *   - Texts (a tab per language): title, slug,    - Publishing: visible, featured (status and date for articles)
 *     secondary fields, summary, details          - Image: the upload and its alternative text in every language
 *   - General data: organisation, dates, skills...
 *   - SEO (collapsed while empty)
 *
 * On narrow screens the side column goes below the main one.
 */
class ContentForm
{
    /**
     * @param  list<Component>  $main
     * @param  list<Component>  $side
     */
    public static function layout(Schema $schema, array $main, array $side): Schema
    {
        return $schema
            ->columns(['default' => 1, 'lg' => 3])
            ->components([
                Group::make($main)->columnSpan(['default' => 1, 'lg' => 2]),
                Group::make($side)->columnSpan(['default' => 1, 'lg' => 1]),
            ]);
    }

    /**
     * Texts of the item, one tab per language.
     *
     * @param  \Closure(string $locale, bool $isDefault): array<Component|Field>  $fields
     */
    public static function texts(\Closure $fields): Section
    {
        return Section::make(__('admin.sections.content'))
            ->schema([Translatable::tabs($fields, 'texts')]);
    }

    /**
     * @param  list<Component|Field>  $fields
     */
    public static function general(array $fields): Section
    {
        return Section::make(__('admin.sections.general'))->schema($fields);
    }

    /**
     * @param  list<Component|Field>  $fields
     */
    public static function publishing(array $fields): Section
    {
        return Section::make(__('admin.sections.publishing'))->schema($fields);
    }

    /**
     * Slug of the detail page, right below the title: the address it belongs to is shown before it.
     *
     * @param  string  $segment  key of the URL segment (projects, experience, blog)
     */
    public static function slug(string $locale, string $segment): TextInput
    {
        return TextInput::make("slug.{$locale}")
            ->label(__('admin.fields.slug'))
            ->helperText(__('admin.help.slug'))
            ->prefix('/'.$locale.'/'.app(SiteUrls::class)->segment($locale, $segment).'/')
            ->maxLength(150);
    }

    /**
     * Title and description for the search engines: collapsed while they are empty in every language.
     */
    public static function seo(): Section
    {
        return Section::make(__('admin.sections.seo'))
            ->description(__('admin.help.seo_section'))
            ->collapsible()
            ->collapsed(fn (?Model $record): bool => ! self::filled($record, ['seo_title', 'seo_description']))
            ->schema([
                Translatable::tabs(fn (string $locale): array => [
                    Fields::counted(TextInput::make("seo_title.{$locale}")
                        ->label(__('admin.fields.seo_title'))
                        ->maxLength(120), Fields::SEO_TITLE_LENGTH),
                    Fields::counted(Textarea::make("seo_description.{$locale}")
                        ->label(__('admin.fields.seo_description'))
                        ->helperText(__('admin.help.seo_description_length'))
                        ->maxLength(300)
                        ->rows(2), Fields::SEO_DESCRIPTION_LENGTH),
                ], 'seo'),
            ]);
    }

    /**
     * Image with its alternative text: one field per language, listed (tabs do not fit the narrow side column).
     */
    public static function image(FileUpload $upload, ?string $altField = null, ?string $description = null): Section
    {
        $components = [$upload];

        if ($altField !== null) {
            $components[] = Fieldset::make(__('admin.fields.image_alt'))
                ->columns(1)
                ->schema(array_map(
                    fn (string $locale): TextInput => TextInput::make("{$altField}.{$locale}")
                        ->label(Translatable::label($locale))
                        ->maxLength(255),
                    app(Locales::class)->active(),
                ));
            $components[] = Text::make(__('admin.help.image_alt'))->color('gray')->size('sm');
        }

        return Section::make(__('admin.sections.image'))->description($description)->schema($components);
    }

    /**
     * Whether any of the given translatable attributes has a text in some language.
     *
     * @param  list<string>  $attributes
     */
    private static function filled(?Model $record, array $attributes): bool
    {
        if ($record === null) {
            return false;
        }

        foreach ($attributes as $attribute) {
            $value = $record->getAttribute($attribute);

            foreach (is_array($value) ? $value : [$value] as $text) {
                if (is_string($text) && trim($text) !== '') {
                    return true;
                }
            }
        }

        return false;
    }
}
