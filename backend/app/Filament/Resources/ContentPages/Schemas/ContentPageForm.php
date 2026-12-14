<?php

namespace App\Filament\Resources\ContentPages\Schemas;

use App\Domain\Content\Enums\PageStatus;
use App\Domain\Content\Models\SeoMetadata;
use App\Domain\Routing\Services\SlugRegistry;
use App\Filament\Resources\Categories\Schemas\CategoryForm;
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

class ContentPageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Page')->columnSpanFull()->persistTabInQueryString()->tabs([
                Tab::make('Page')->schema([
                    TextInput::make('title')->required()->maxLength(191)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Get $get, Set $set, ?string $state, string $operation) {
                            if ($operation === 'create' && blank($get('slug'))) {
                                $set('slug', SlugRegistry::suggest((string) $state));
                            }
                        }),
                    TextInput::make('slug')->label('URL slug')->maxLength(SlugRegistry::MAX_LENGTH)
                        ->regex(SlugRegistry::PATTERN)
                        ->prefix('/')->suffix('/')
                        ->helperText('For example delivery-policy, return-policy, privacy-policy, terms-and-conditions. Changing it adds a 301 redirect from the old URL.'),
                    Radio::make('status')->options(PageStatus::options())->default(PageStatus::Draft->value)->required()->inline()
                        ->helperText('Draft pages are hidden from the store and return 404.'),
                    RichEditor::make('body_html')->label('Page text')->columnSpanFull()
                        ->toolbarButtons(CategoryForm::TOOLBAR)->fileAttachments(false)
                        ->helperText('Write your own policy text. Delivery charges, return rules and legal terms must match how your store really works.'),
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
                            ->helperText('Leave empty to use the page title.'),
                        Textarea::make('meta_description')->maxLength(320)->rows(3),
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
