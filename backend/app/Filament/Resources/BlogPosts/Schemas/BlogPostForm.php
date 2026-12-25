<?php

namespace App\Filament\Resources\BlogPosts\Schemas;

use App\Domain\Content\Enums\PageStatus;
use App\Domain\Content\Models\SeoMetadata;
use App\Domain\Routing\Services\SlugRegistry;
use App\Filament\Resources\Categories\Schemas\CategoryForm;
use App\Filament\Support\MediaPicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class BlogPostForm
{
    public static function configure(Schema $schema): Schema
    {
        $tz = (string) config('store.display_timezone', 'Asia/Dhaka');

        return $schema->components([
            Tabs::make('Post')->columnSpanFull()->persistTabInQueryString()->tabs([
                Tab::make('Post')->schema([
                    TextInput::make('title')->required()->maxLength(191)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Get $get, Set $set, ?string $state, string $operation) {
                            if ($operation === 'create' && blank($get('slug'))) {
                                $set('slug', SlugRegistry::suggest((string) $state));
                            }
                        }),
                    TextInput::make('slug')->label('URL slug')->maxLength(SlugRegistry::MAX_LENGTH)
                        ->regex(SlugRegistry::PATTERN)
                        ->prefix('/blog/')->suffix('/')
                        ->helperText('Changing it adds a 301 redirect from the old URL.'),
                    Radio::make('status')->options(PageStatus::options())->default(PageStatus::Draft->value)->required()->inline()
                        ->helperText('Draft posts are hidden from the store.'),
                    DateTimePicker::make('published_at')->label('Publish date')->timezone($tz)->seconds(false)
                        ->helperText('Empty = now when published. A future date keeps the post hidden until then.'),
                    TextInput::make('author_name')->label('Author')->maxLength(120),
                    Textarea::make('excerpt')->label('Short summary')->maxLength(500)->rows(3)
                        ->helperText('Shown on the blog list and used as the search description when SEO description is empty.'),
                    MediaPicker::path('image_path')->label('Featured image'),
                    TextInput::make('image_alt')->label('Image alt text')->maxLength(191)
                        ->helperText('Describe what the picture shows.'),
                    RichEditor::make('body_html')->label('Article')->columnSpanFull()
                        ->toolbarButtons(CategoryForm::TOOLBAR)->fileAttachments(false),
                ])->columns(2),
                Tab::make('FAQ')->schema([
                    Repeater::make('faqs')->relationship()
                        ->defaultItems(0)
                        ->addActionLabel('Add question')
                        ->orderColumn('sort_order')
                        ->reorderable()
                        ->collapsible()
                        ->itemLabel(fn (array $state): ?string => $state['question'] ?? null)
                        ->schema([
                            TextInput::make('question')->required()->maxLength(255),
                            RichEditor::make('answer_html')->label('Answer')->required()
                                ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList']])
                                ->fileAttachments(false),
                            Toggle::make('is_active')->label('Show')->default(true),
                        ]),
                ]),
                Tab::make('SEO')->schema([
                    Group::make()->relationship('seo')->schema([
                        TextInput::make('meta_title')->maxLength(191)
                            ->helperText('Leave empty to use the post title.'),
                        Textarea::make('meta_description')->maxLength(320)->rows(3)
                            ->helperText('Leave empty to use the short summary.'),
                        Select::make('robots')->options(array_combine(SeoMetadata::ROBOTS_OPTIONS, SeoMetadata::ROBOTS_OPTIONS))
                            ->placeholder('Default (index, follow)'),
                        TextInput::make('og_title')->label('Social title')->maxLength(191),
                        Textarea::make('og_description')->label('Social description')->maxLength(320)->rows(2),
                    ]),
                ]),
            ]),
        ]);
    }
}
