<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Domain\Catalog\Models\AttributeSet;
use App\Domain\Catalog\Models\Category;
use App\Domain\Content\Models\SeoMetadata;
use App\Domain\Routing\Services\SlugRegistry;
use App\Models\User;
use Filament\Forms\Components\FileUpload;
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
use Illuminate\Support\Facades\Gate;

class CategoryForm
{
    /** Toolbar matches the server allow-list in App\Support\Html\RichText. */
    public const TOOLBAR = [
        ['bold', 'italic', 'link'],
        ['h2', 'h3'],
        ['blockquote', 'bulletList', 'orderedList'],
        ['table'],
        ['undo', 'redo'],
    ];

    public static function configure(Schema $schema): Schema
    {
        $structureLocked = fn (): bool => ! self::canManageStructure();

        return $schema->components([
            Tabs::make('Category')->columnSpanFull()->persistTabInQueryString()->tabs([
                Tab::make('General')->schema([
                    TextInput::make('name')->required()->maxLength(120)
                        ->disabled($structureLocked)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Get $get, Set $set, ?string $state, string $operation) {
                            if ($operation === 'create' && blank($get('slug'))) {
                                $set('slug', SlugRegistry::suggest((string) $state));
                            }
                        }),
                    TextInput::make('slug')->label('URL slug')->maxLength(SlugRegistry::MAX_LENGTH)
                        ->disabled($structureLocked)
                        ->regex(SlugRegistry::PATTERN)
                        ->helperText('Lowercase English letters, numbers and hyphens. Changing it adds a 301 redirect from the old URL automatically.'),
                    Select::make('parent_id')->label('Parent category')
                        ->disabled($structureLocked)
                        ->options(fn (?Category $record) => self::parentOptions($record))
                        ->searchable()
                        ->placeholder('None (top level)')
                        ->helperText('Up to 3 levels: category → sub-category → child category.'),
                    Select::make('attribute_set_id')->label('Attribute set')
                        ->disabled($structureLocked)
                        ->options(fn () => AttributeSet::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->placeholder('None')
                        ->helperText('Which attributes products in this category use (size, colour, author …).'),
                    TextInput::make('sort_order')->numeric()->integer()->default(0)->disabled($structureLocked),
                    Toggle::make('is_active')->label('Visible on the store')->default(true)->disabled($structureLocked),
                    FileUpload::make('image_path')->label('Image')
                        ->disabled($structureLocked)
                        ->image()->disk('public')->directory('categories')->visibility('public')
                        ->maxSize(2048)->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp']),
                    TextInput::make('image_alt')->label('Image alt text')->maxLength(191)
                        ->helperText('Describe the image for screen readers. Do not stuff keywords.'),
                ])->columns(2),

                Tab::make('Page content')->schema([
                    RichEditor::make('intro_html')->label('Top intro (above the products)')
                        ->toolbarButtons(self::TOOLBAR)->fileAttachments(false),
                    Toggle::make('show_price_table')->label('Show live price table')
                        ->helperText('Lists this category\'s products with current price and stock status.'),
                    RichEditor::make('bottom_content_html')->label('Bottom content')
                        ->toolbarButtons(self::TOOLBAR)->fileAttachments(false),
                ]),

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
                            ->helperText('Leave empty to use the category name.'),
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

    public static function canManageStructure(): bool
    {
        $user = auth()->user();

        return $user instanceof User && Gate::forUser($user)->allows('manageStructure', Category::class);
    }

    /**
     * Categories that can take a child: depth 1–2, never the record itself or
     * its descendants. Final checks run in CategoryService.
     *
     * @return array<int, string>
     */
    private static function parentOptions(?Category $record): array
    {
        return Category::query()
            ->where('depth', '<', Category::MAX_DEPTH)
            ->when($record, fn ($q) => $q
                ->whereKeyNot($record->getKey())
                ->where('path', 'not like', str_replace(['%', '_'], ['\%', '\_'], $record->path).'/%'))
            ->orderBy('path')
            ->pluck('path', 'id')
            ->all();
    }
}
