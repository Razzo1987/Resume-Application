<?php

namespace App\Filament\Resources\Experiences\Schemas;

use App\Enums\ExperienceKind;
use App\Filament\Resources\Organizations\Schemas\OrganizationForm;
use App\Filament\Support\ContentForm;
use App\Filament\Support\Fields;
use App\Models\Organization;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ExperienceForm
{
    public static function configure(Schema $schema, ExperienceKind $kind): Schema
    {
        return ContentForm::layout($schema, main: [
            ContentForm::texts(fn (string $locale, bool $isDefault): array => [
                TextInput::make("role.{$locale}")
                    ->label(__('admin.fields.role'))
                    ->required($isDefault)
                    ->maxLength(255),
                ContentForm::slug($locale, 'experience'),
                TextInput::make("location.{$locale}")
                    ->label(__('admin.fields.location'))
                    ->maxLength(255),
                Fields::richSummary("summary.{$locale}")
                    ->label(__('admin.fields.summary'))
                    ->helperText(__('admin.help.summary')),
                Fields::richText("details.{$locale}", 'experiences/content')
                    ->label(__('admin.fields.details'))
                    ->helperText(__('admin.help.details')),
            ]),
            ContentForm::general([
                Hidden::make('kind')->default($kind->value),
                Select::make('organization_id')
                    ->label(__('admin.fields.organization'))
                    ->relationship('organization', 'name')
                    ->searchable()
                    ->preload()
                    ->createOptionForm(OrganizationForm::fields())
                    ->createOptionUsing(fn (array $data): int => Organization::query()->create($data)->getKey()),
                Fields::period(),
                Fields::skills(),
            ]),
            ContentForm::seo(),
        ], side: [
            ContentForm::publishing([Fields::visible()]),
            ContentForm::image(Fields::image('image', 'experiences'), 'image_alt', __('admin.help.experience_image')),
        ]);
    }
}
