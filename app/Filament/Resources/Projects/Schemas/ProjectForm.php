<?php

namespace App\Filament\Resources\Projects\Schemas;

use App\Filament\Resources\Organizations\Schemas\OrganizationForm;
use App\Filament\Support\ContentForm;
use App\Filament\Support\Fields;
use App\Models\Experience;
use App\Models\Organization;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ProjectForm
{
    public static function configure(Schema $schema): Schema
    {
        return ContentForm::layout($schema, main: [
            ContentForm::texts(fn (string $locale, bool $isDefault): array => [
                TextInput::make("title.{$locale}")
                    ->label(__('admin.fields.title'))
                    ->required($isDefault)
                    ->maxLength(255),
                ContentForm::slug($locale, 'projects'),
                Grid::make(2)->schema([
                    TextInput::make("role.{$locale}")->label(__('admin.fields.role'))->maxLength(255),
                    TextInput::make("sector.{$locale}")->label(__('admin.fields.sector'))->maxLength(255),
                ]),
                Fields::richSummary("summary.{$locale}")
                    ->label(__('admin.fields.summary'))
                    ->helperText(__('admin.help.summary')),
                Fields::richText("details.{$locale}", 'projects/content')
                    ->label(__('admin.fields.details'))
                    ->helperText(__('admin.help.details')),
            ]),
            ContentForm::general([
                Grid::make(2)->schema([
                    Select::make('experience_id')
                        ->label(__('admin.fields.experience'))
                        ->helperText(__('admin.help.project_experience'))
                        ->relationship('experience', 'id', self::experienceQuery(...))
                        ->getOptionLabelFromRecordUsing(fn (Experience $record): string => trim($record->t('role').' · '.($record->organization->name ?? ''), ' ·'))
                        ->searchable()
                        ->preload(),
                    Select::make('client_id')
                        ->label(__('admin.fields.client'))
                        ->relationship('client', 'name')
                        ->searchable()
                        ->preload()
                        ->createOptionForm(OrganizationForm::fields())
                        ->createOptionUsing(fn (array $data): int => Organization::query()->create($data)->getKey()),
                ]),
                Fields::period(),
                Fields::skills(),
            ]),
            ContentForm::seo(),
        ], side: [
            ContentForm::publishing([
                Fields::visible(),
                Toggle::make('is_featured')->label(__('admin.fields.is_featured'))->helperText(__('admin.help.project_featured')),
            ]),
            ContentForm::image(Fields::image('image', 'projects'), 'image_alt'),
        ]);
    }

    /**
     * @param  Builder<Experience>  $query
     * @return Builder<Experience>
     */
    private static function experienceQuery(Builder $query): Builder
    {
        return $query->with('organization')->chronological();
    }
}
