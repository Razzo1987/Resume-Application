<?php

namespace App\Filament\Resources\Articles\Schemas;

use App\Enums\ArticleStatus;
use App\Filament\Support\ContentForm;
use App\Filament\Support\Fields;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ArticleForm
{
    public static function configure(Schema $schema): Schema
    {
        return ContentForm::layout($schema, main: [
            ContentForm::texts(fn (string $locale, bool $isDefault): array => [
                TextInput::make("title.{$locale}")->label(__('admin.fields.title'))->required($isDefault)->maxLength(255),
                ContentForm::slug($locale, 'blog'),
                Fields::counted(Textarea::make("excerpt.{$locale}")->label(__('admin.fields.excerpt'))->helperText(__('admin.help.excerpt'))->rows(3)->maxLength(300), Fields::SEO_DESCRIPTION_LENGTH),
                Fields::richText("body.{$locale}", 'articles/content')
                    ->label(__('admin.fields.body')),
            ]),
        ], side: [
            ContentForm::publishing([
                Select::make('status')->label(__('admin.fields.status'))->options(ArticleStatus::class)->default(ArticleStatus::Draft->value)->required(),
                DateTimePicker::make('published_at')
                    ->label(__('admin.fields.published_at'))
                    ->helperText(__('admin.help.published_at'))
                    ->native(false)
                    ->seconds(false),
            ]),
            ContentForm::image(Fields::image('cover_image', 'articles', 2000), 'cover_alt'),
        ]);
    }
}
