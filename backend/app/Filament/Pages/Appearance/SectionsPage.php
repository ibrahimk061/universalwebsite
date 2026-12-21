<?php

namespace App\Filament\Pages\Appearance;

use App\Domain\Appearance\Support\Sections;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Media\Models\Media;
use App\Filament\Resources\Categories\Schemas\CategoryForm;
use App\Filament\Support\MediaOptions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;

/**
 * Appearance → Sections: the homepage builder. Add from the library,
 * drag to reorder, clone, switch off, schedule and pick devices.
 */
class SectionsPage extends AppearancePage
{
    protected static ?string $slug = 'appearance/sections';

    protected static ?string $title = 'Homepage sections';

    protected static ?string $navigationLabel = 'Sections';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?int $navigationSort = 7;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->afterDraftChanged();
    }

    protected function afterDraftChanged(): void
    {
        $this->form->fill(['sections' => $this->service()->draftData()['sections']]);
    }

    public function form(Schema $schema): Schema
    {
        $blocks = [];
        foreach (Sections::TYPES as $type => [$label, $variants]) {
            $blocks[] = Block::make($type)->label($label)
                ->label(fn (?array $state) => $state === null ? $label
                    : $label.(($state['title'] ?? null) ? ' — '.$state['title'] : '').(($state['enabled'] ?? true) ? '' : ' (off)'))
                ->schema(array_merge($this->common($variants), $this->fields($type)));
        }

        return $schema->components([
            Builder::make('sections')->hiddenLabel()->blocks($blocks)
                ->maxItems(Sections::MAX_SECTIONS)->reorderable()->reorderableWithButtons()
                ->collapsible()->collapsed()->cloneable()->blockPickerColumns(2)
                ->addActionLabel('Add a section'),
        ])->statePath('data');
    }

    /**
     * @param  list<string>  $variants
     * @return list<mixed>
     */
    private function common(array $variants): array
    {
        $tz = (string) config('store.display_timezone');

        return [
            Hidden::make('id'),
            Grid::make(4)->schema([
                Toggle::make('enabled')->label('Show')->default(true)->inline(false),
                TextInput::make('title')->label('Heading (optional)')->maxLength(80)->columnSpan(2),
                Select::make('visible_on')->label('Devices')->options(Sections::VISIBLE_ON)->default('all')->selectablePlaceholder(false),
                Select::make('variant')->label('Style')->options(array_combine($variants, array_map('ucfirst', $variants)))
                    ->default($variants[0])->selectablePlaceholder(false)->visible(count($variants) > 1),
                DateTimePicker::make('starts_at')->label('Show from')->timezone($tz)->seconds(false),
                DateTimePicker::make('ends_at')->label('Show until')->timezone($tz)->seconds(false),
            ]),
        ];
    }

    private function image(string $name, string $label, bool $required = false): Select
    {
        return Select::make($name)->label($label)->required($required)->searchable()->allowHtml()
            ->options(fn () => MediaOptions::images(null))
            ->getOptionLabelUsing(fn ($value) => ($m = Media::query()->find($value)) ? MediaOptions::label($m) : null);
    }

    /** Optional promo banner shown beside the products (left on desktop, above on mobile). */
    private function sideBanner(): Fieldset
    {
        return Fieldset::make('Side banner (optional)')->statePath('banner')->columns(2)->schema([
            $this->image('image_media_id', 'Image'),
            Select::make('tone')->options(Sections::BANNER_TONES)->default('dark')->selectablePlaceholder(false),
            TextInput::make('eyebrow')->label('Small text above')->maxLength(40),
            TextInput::make('heading')->maxLength(60),
            TextInput::make('text')->maxLength(120),
            TextInput::make('cta_label')->label('Button text')->maxLength(30),
            TextInput::make('link')->maxLength(500)->placeholder('/offers/'),
        ]);
    }

    private function tiles(int $min, int $max): Repeater
    {
        return Repeater::make('tiles')->label('Promo tiles')->schema([
            $this->image('image_media_id', 'Image', true),
            TextInput::make('label')->maxLength(60),
            TextInput::make('link')->required()->maxLength(500)->placeholder('/offers/'),
        ])->columns(3)->minItems($min)->maxItems($max)->defaultItems($min)->reorderable();
    }

    /**
     * @return list<mixed>
     */
    private function fields(string $type): array
    {
        return match ($type) {
            'hero_slider' => [
                Repeater::make('slides')->schema([
                    $this->image('image_media_id', 'Image (desktop)', true),
                    $this->image('mobile_image_media_id', 'Image (mobile, optional)'),
                    TextInput::make('heading')->maxLength(80),
                    TextInput::make('text')->maxLength(200),
                    TextInput::make('cta_label')->label('Button text')->maxLength(30),
                    TextInput::make('link')->maxLength(500)->placeholder('/new-arrivals/'),
                ])->columns(2)->minItems(1)->maxItems(6)->defaultItems(1)->reorderable()->collapsible(),
                $this->tiles(0, 2),
            ],
            'image_banner' => [
                $this->image('image_media_id', 'Image (desktop)', true),
                $this->image('mobile_image_media_id', 'Image (mobile, optional)'),
                TextInput::make('alt')->label('Alt text')->maxLength(150),
                TextInput::make('link')->maxLength(500),
            ],
            'dual_promo' => [$this->tiles(2, 2)],
            'offer_banners' => [
                Repeater::make('items')->label('Banners')
                    ->helperText('Row: 2 to 4 equal banners. Feature: exactly 3 (one large, two stacked). Wide-narrow: exactly 2.')
                    ->schema([
                        $this->image('image_media_id', 'Image', true),
                        TextInput::make('link')->required()->maxLength(500)->placeholder('/offers/'),
                        TextInput::make('heading')->maxLength(60),
                        TextInput::make('text')->maxLength(120),
                        TextInput::make('cta_label')->label('Button text')->maxLength(30),
                    ])->columns(2)->minItems(2)->maxItems(4)->defaultItems(2)->reorderable()->collapsible(),
            ],
            'marquee' => [
                Repeater::make('messages')->simple(TextInput::make('text')->required()->maxLength(120))
                    ->minItems(1)->maxItems(10)->defaultItems(1),
                TextInput::make('link')->maxLength(500),
            ],
            'promo_strip' => [
                TextInput::make('highlight')->label('Big value (e.g. 25%)')->maxLength(12),
                TextInput::make('highlight_note')->label('Under the value (e.g. OFF)')->maxLength(12),
                TextInput::make('heading')->required()->maxLength(60),
                TextInput::make('text')->maxLength(140),
                TextInput::make('cta_label')->label('Button text')->maxLength(30),
                TextInput::make('link')->maxLength(500)->placeholder('/offers/'),
                $this->image('image_media_id', 'Background image (optional)'),
            ],
            'product_grid' => [
                Select::make('source')->options(Sections::PRODUCT_SOURCES)->required()->default('featured')->live(),
                Select::make('category_id')->label('Category')->searchable()
                    ->options(fn () => Category::query()->orderBy('path')->pluck('path', 'id')->all())
                    ->visible(fn (Get $get) => $get('source') === 'category')->required(fn (Get $get) => $get('source') === 'category'),
                Select::make('product_ids')->label('Products (in this order)')->multiple()->searchable()
                    ->getSearchResultsUsing(fn (string $search) => Product::query()->where('name', 'like', '%'.$search.'%')->limit(50)->pluck('name', 'id')->all())
                    ->getOptionLabelsUsing(fn (array $values) => Product::query()->whereIn('id', $values)->pluck('name', 'id')->all())
                    ->maxItems(24)
                    ->visible(fn (Get $get) => $get('source') === 'manual')->required(fn (Get $get) => $get('source') === 'manual'),
                TextInput::make('limit')->label('How many')->numeric()->integer()->minValue(4)->maxValue(24)->default(8)->required(),
                TextInput::make('view_all_link')->label('"View all" link (optional)')->maxLength(500),
                $this->sideBanner(),
            ],
            'deal_countdown' => [
                Select::make('source')->options(['sale' => 'Every product with a dated sale', 'manual' => 'Hand-picked'])->required()->default('sale')->live()
                    ->helperText('Only products whose sale has an end date are shown, soonest first. Set sale dates on the product variants.'),
                Select::make('product_ids')->label('Products')->multiple()->searchable()
                    ->getSearchResultsUsing(fn (string $search) => Product::query()->where('name', 'like', '%'.$search.'%')->limit(50)->pluck('name', 'id')->all())
                    ->getOptionLabelsUsing(fn (array $values) => Product::query()->whereIn('id', $values)->pluck('name', 'id')->all())
                    ->maxItems(12)
                    ->visible(fn (Get $get) => $get('source') === 'manual')->required(fn (Get $get) => $get('source') === 'manual'),
                TextInput::make('limit')->label('How many')->numeric()->integer()->minValue(4)->maxValue(12)->default(8)->required(),
                TextInput::make('view_all_link')->label('"View all" link (optional)')->maxLength(500),
            ],
            'category_showcase' => [
                Select::make('category_ids')->label('Categories (in this order)')->multiple()->required()->maxItems(12)
                    ->options(fn () => Category::query()->orderBy('path')->pluck('path', 'id')->all())->searchable(),
            ],
            'category_tabs' => [
                Select::make('category_ids')->label('Categories, one tab each (in this order)')->multiple()->required()
                    ->minItems(2)->maxItems(6)
                    ->options(fn () => Category::query()->orderBy('path')->pluck('path', 'id')->all())->searchable(),
                TextInput::make('limit')->label('Products per tab')->numeric()->integer()->minValue(4)->maxValue(12)->default(8)->required(),
            ],
            'brand_showcase' => [
                Repeater::make('items')->label('Brands (in this order)')
                    ->helperText('Only brands with a logo and marked active are shown. Add logos under Catalog → Brands.')
                    ->schema([
                        Select::make('brand_id')->label('Brand')->required()->searchable()->distinct()
                            ->options(fn () => Brand::query()->orderBy('name')->pluck('name', 'id')->all()),
                        TextInput::make('link')->label('Link (optional)')->maxLength(500)
                            ->helperText('e.g. a category page filtered by this brand'),
                    ])->columns(2)->minItems(1)->maxItems(24)->defaultItems(1)->reorderable(),
            ],
            'service_cards' => [
                Repeater::make('cards')->schema([
                    Select::make('icon')->options(Sections::SERVICE_ICONS)->required(),
                    TextInput::make('title')->required()->maxLength(40),
                    TextInput::make('text')->maxLength(120),
                ])->columns(3)->minItems(1)->maxItems(6)->defaultItems(3)->reorderable(),
            ],
            'product_reviews' => [
                TextInput::make('limit')->label('How many reviews')->numeric()->integer()->minValue(3)->maxValue(12)->default(6)->required()
                    ->helperText('Shows the newest reviews that staff approved in Catalog → Reviews. The section is hidden until there is at least one.'),
            ],
            'testimonials' => [
                Repeater::make('items')->label('Reviews')
                    ->helperText('Only real reviews from real customers, with their permission. Never write or edit reviews yourself.')
                    ->schema([
                        TextInput::make('name')->required()->maxLength(60),
                        TextInput::make('location')->maxLength(60),
                        Textarea::make('quote')->required()->maxLength(400)->rows(3)->columnSpanFull(),
                    ])->columns(2)->minItems(1)->maxItems(12)->defaultItems(1)->reorderable()->collapsible(),
            ],
            'video' => [
                TextInput::make('url')->label('YouTube or Vimeo link')->required()->url()->maxLength(500),
            ],
            'rich_text' => [
                RichEditor::make('html')->label('Text')->required()->toolbarButtons(CategoryForm::TOOLBAR)->fileAttachments(false),
            ],
            'faq' => [
                Repeater::make('items')->label('Questions')->schema([
                    TextInput::make('question')->required()->maxLength(200),
                    RichEditor::make('answer')->required()->toolbarButtons(CategoryForm::TOOLBAR)->fileAttachments(false),
                ])->minItems(1)->maxItems(20)->defaultItems(1)->reorderable()->collapsible()
                    ->itemLabel(fn (array $state): ?string => $state['question'] ?? null),
            ],
        };
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save draft')->submit('save')])]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        try {
            $this->guard(fn () => $this->service()->saveSections((array) ($data['sections'] ?? []), $this->actor()));
        } catch (Halt) {
            return;
        }
        $this->afterDraftChanged(); // new sections get their stored ids
        Notification::make()->success()->title('Sections saved to draft')->body('Preview, then Publish to make them live.')->send();
    }
}
