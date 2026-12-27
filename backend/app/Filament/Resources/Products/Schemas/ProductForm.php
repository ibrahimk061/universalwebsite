<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Domain\Catalog\Enums\ProductLinkType;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Enums\StockStatus;
use App\Domain\Catalog\Exceptions\CategoryRuleViolation;
use App\Domain\Catalog\Models\AttributeValue;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductTag;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductMerchandising;
use App\Domain\Catalog\Support\Specifications;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Media\Models\Media;
use App\Domain\Routing\Services\SlugRegistry;
use App\Domain\Shipping\Models\ShippingClass;
use App\Domain\Tax\Models\VatRate;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Categories\Schemas\CategoryForm;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\RelationManagers\VariantsRelationManager;
use App\Filament\Resources\ShippingZones\ShippingZoneResource;
use App\Filament\Support\MediaImageField;
use App\Filament\Support\MediaPickerTable;
use App\Filament\Support\MoneyInput;
use App\Filament\Support\SeoChecklist;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\ModalTableSelect;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        $isType = fn (ProductType ...$types) => fn (Get $get): bool => in_array(
            $get('type') instanceof ProductType ? $get('type') : ProductType::tryFrom((string) $get('type')),
            $types,
            true,
        );

        $editor = fn (string $name, string $label) => RichEditor::make($name)->label($label)
            ->toolbarButtons(CategoryForm::TOOLBAR)->fileAttachments(false);

        // Layout follows the owner's FlowTech product page (WooCommerce style): a main column
        // with the content and a "Product data" box, and a sidebar with publish/images/taxonomy.
        return $schema->columns(['default' => 1, 'lg' => 3, '2xl' => 4])->components([
            Group::make()->columnSpan(['default' => 1, 'lg' => 2, '2xl' => 3])->schema([
                Section::make()->schema([
                    TextInput::make('name')->hiddenLabel()->placeholder('Product name')->required()->maxLength(191)
                        ->extraInputAttributes(['class' => 'text-lg font-semibold'])
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Get $get, Set $set, ?string $state, string $operation) {
                            if ($operation === 'create' && blank($get('slug'))) {
                                $set('slug', SlugRegistry::suggest((string) $state));
                            }
                        }),
                    TextInput::make('slug')->label('Permalink')->required()->maxLength(SlugRegistry::MAX_LENGTH)
                        ->regex(SlugRegistry::PATTERN)->live(onBlur: true)
                        ->prefix(rtrim((string) config('store.storefront_url'), '/').'/')->suffix('/')
                        ->helperText('Changing it later adds a 301 redirect from the old address.'),
                ]),

                Section::make('Product description')->collapsible()->schema([
                    $editor('description_html', 'Description')->hiddenLabel(),
                ]),

                Section::make('Frequently Asked Questions (FAQ)')->collapsible()
                    ->description('Shown after the description on the product page, with FAQPage data for Google.')
                    ->schema([
                        Repeater::make('faqs')->hiddenLabel()->relationship()
                            ->defaultItems(0)->addActionLabel('Add FAQ')
                            ->orderColumn('sort_order')->reorderable()->collapsible()
                            ->itemLabel(fn (array $state): ?string => $state['question'] ?? null)
                            ->schema([
                                TextInput::make('question')->required()->maxLength(255),
                                RichEditor::make('answer_html')->label('Answer')->required()
                                    ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList']])->fileAttachments(false),
                                Toggle::make('is_active')->label('Show')->default(true),
                            ]),
                    ]),

                Section::make('Product data')->schema([
                    Tabs::make('Product data')->vertical()->contained(false)->persistTabInQueryString('product-tab')->tabs([
                        Tab::make('General')->icon(Heroicon::OutlinedCog6Tooth)->columns(2)->schema([
                            Select::make('type')->label('Product type')->options(self::enumOptions(ProductType::cases()))
                                ->required()->default(ProductType::Simple->value)->live()
                                ->disabledOn('edit')->dehydrated(fn (string $operation) => $operation === 'create')
                                ->helperText('Simple, variable (sizes/colours) or bundle. Cannot be changed later.'),
                            Select::make('vat_rate_id')->label('VAT rate')
                                ->options(fn () => VatRate::query()->where('is_active', true)->orderBy('sort_order')->get()
                                    ->mapWithKeys(fn (VatRate $r) => [$r->id => $r->label()])->all())
                                ->placeholder('Store default')
                                ->disabled(fn () => ! (auth()->user()?->can(Permission::PricesManage->value) ?? false))
                                ->helperText('Prices are without VAT; this rate is added at checkout.'),
                            Group::make()->columnSpanFull()->columns(2)
                                ->visible(fn (Get $get, string $operation) => $operation === 'create'
                                    && $isType(ProductType::Simple, ProductType::Bundle)($get))
                                ->schema([
                                    MoneyInput::make('variant_regular_price', 'Regular price')->required(),
                                    MoneyInput::make('variant_sale_price', 'Sale price')
                                        ->helperText('Optional. Must be lower than the regular price.'),
                                    DateTimePicker::make('variant_sale_starts_at')->label('Sale starts')->timezone((string) config('store.display_timezone'))->seconds(false)
                                        ->helperText('Optional. Empty = the sale price applies now.'),
                                    DateTimePicker::make('variant_sale_ends_at')->label('Sale ends')->timezone((string) config('store.display_timezone'))->seconds(false)
                                        ->helperText('Optional. Empty = until you remove the sale price.'),
                                    MoneyInput::make('variant_cost_price', 'Cost price')
                                        ->visible(fn () => auth()->user()?->can(Permission::PricesViewCost->value) ?? false)
                                        ->helperText('Only visible to the owner.'),
                                ]),
                            Text::make(fn (string $operation, Get $get) => $operation === 'edit'
                                ? 'Prices, sale dates and stock are set per variant in the Variations tab.'
                                : ($isType(ProductType::Variable)($get) ? 'Save the product, then add sizes/colours and their prices in the Variations tab.' : ''))
                                ->columnSpanFull(),
                        ]),

                        Tab::make('Inventory')->icon(Heroicon::OutlinedArchiveBox)->columns(2)->schema([
                            TextInput::make('product_code')->required()->maxLength(48)
                                ->regex('/^[A-Za-z0-9][A-Za-z0-9\-_]*$/')
                                ->helperText('Your internal code, e.g. BB-RMP-001. Generated SKUs start with it.'),
                            TextInput::make('variant_sku')->label('SKU')->maxLength(64)
                                ->visibleOn('create')->helperText('Leave empty to use the product code.'),
                            TextInput::make('variant_barcode')->label('Barcode')->maxLength(64)->visibleOn('create'),
                            Text::make('Stock is a manual In stock / Out of stock per variant (no quantities). Change it in Variations or Catalog → Stock status.')
                                ->columnSpanFull(),
                        ]),

                        Tab::make('Shipping')->icon(Heroicon::OutlinedTruck)->columns(4)->schema([
                            Select::make('shipping_class_id')->label('Shipping class')->columnSpanFull()
                                ->options(fn () => ShippingClass::query()->orderBy('name')->pluck('name', 'id')->all())
                                ->placeholder('No class')
                                ->helperText('Delivery options charged "per shipping class" use this class\'s rate.'),
                            TextInput::make('weight_grams')->label('Weight (g)')->numeric()->integer()->minValue(0),
                            TextInput::make('length_mm')->label('Length (mm)')->numeric()->integer()->minValue(0),
                            TextInput::make('width_mm')->label('Width (mm)')->numeric()->integer()->minValue(0),
                            TextInput::make('height_mm')->label('Height (mm)')->numeric()->integer()->minValue(0),
                            Text::make(fn () => new HtmlString('Delivery charges come from <a href="'.e(ShippingZoneResource::getUrl('index')).'" target="_blank" style="text-decoration:underline">Shipping zones</a> (flat rate, free delivery, pickup per zone); a flat rate charged per shipping class uses the class chosen above.'))
                                ->columnSpanFull(),
                        ]),

                        Tab::make('Attributes')->icon(Heroicon::OutlinedSwatch)->schema([
                            Select::make('descriptive_value_ids')->label('Product details')->multiple()
                                ->options(fn () => self::descriptiveValueOptions())->searchable()
                                ->helperText('Details shown in Specifications, like Material: Cotton. Sizes and colours that customers choose are set in Variations.'),
                        ]),

                        Tab::make('Variations')->icon(Heroicon::OutlinedSquares2x2)->schema([
                            Text::make('Save the product first. Then generate variations from attributes (e.g. every Size × Colour) and set each one\'s SKU, price and stock here.')
                                ->visibleOn('create'),
                            Livewire::make(VariantsRelationManager::class, fn (?Model $record) => ['ownerRecord' => $record, 'pageClass' => EditProduct::class])
                                ->key('product-variants')
                                ->visible(fn (?Model $record) => $record !== null),
                        ]),

                        Tab::make('Bundle')->icon(Heroicon::OutlinedGift)->visible($isType(ProductType::Bundle))->schema([
                            Repeater::make('bundle_items')->label('What is inside')
                                ->defaultItems(0)->addActionLabel('Add item')->columns(2)
                                ->schema([
                                    Select::make('component_variant_id')->label('Product')
                                        ->options(fn () => self::componentOptions())->searchable()->required()->distinct(),
                                    TextInput::make('quantity')->numeric()->integer()->minValue(1)->maxValue(99)->default(1)->required(),
                                ]),
                        ]),

                        Tab::make('Linked products')->icon(Heroicon::OutlinedLink)->schema([
                            self::linkSelect(ProductLinkType::Upsell),
                            self::linkSelect(ProductLinkType::CrossSell),
                            self::linkSelect(ProductLinkType::Related),
                        ]),

                        Tab::make('Frequently bought together')->icon(Heroicon::OutlinedShoppingCart)->schema([
                            self::linkSelect(ProductLinkType::FrequentlyBoughtTogether),
                        ]),

                        Tab::make('Advanced')->icon(Heroicon::OutlinedAdjustmentsHorizontal)->schema([
                            TagsInput::make('key_features')->placeholder('Add a feature and press Enter'),
                            Textarea::make('care_instructions')->rows(3),
                            TextInput::make('age_guidance')->maxLength(191)->placeholder('e.g. 0–6 months'),
                            $editor('intro_html', 'Top intro (above the product details)'),
                            $editor('bottom_content_html', 'Bottom content'),
                            $editor('shipping_return_html', 'Shipping & Return tab (optional)')
                                ->helperText('Only if this product differs. Empty shows the store-wide page chosen in Settings → Business settings.'),
                            $editor('warranty_html', 'Warranty & After Sales Support tab (optional)')
                                ->helperText('Write only the warranty the supplier really gives. Empty shows the store-wide page.'),
                        ]),
                    ]),
                ]),

                Section::make('Specifications')->key('specifications')->icon(Heroicon::OutlinedTableCells)->collapsible()
                    ->description('Shown in the Specifications tab, in sections (e.g. General, Size & fit). Product details from Attributes are listed first.')
                    ->headerActions([
                        Action::make('paste_specifications')->label('Paste importer')->icon(Heroicon::OutlinedClipboardDocument)->color('gray')
                            ->modalHeading('Paste specifications')->modalSubmitActionLabel('Create specifications')
                            ->schema([
                                Textarea::make('text')->hiddenLabel()->rows(10)->required()
                                    ->placeholder("Paste rows from a website table, Excel or a brochure\n\nGeneral\nMaterial: 100% cotton\nCare\tMachine wash cold")
                                    ->helperText('Supports tabs, colons and dashes. A short line on its own starts a new section.'),
                                Radio::make('mode')->options(['append' => 'Add to the list', 'replace' => 'Replace all'])->default('append')->inline(),
                            ])
                            ->action(function (array $data, Get $get, Set $set): void {
                                $parsed = Specifications::parse((string) $data['text']);
                                if ($parsed === []) {
                                    Notification::make()->danger()->title('No specification rows found in that text.')->send();

                                    return;
                                }
                                $current = ($data['mode'] ?? 'append') === 'replace' ? [] : array_values((array) $get('specification_groups'));
                                $set('specification_groups', [...$current, ...$parsed]);
                                $rows = array_sum(array_map(fn (array $g) => count($g['rows']), $parsed));
                                Notification::make()->success()->title("Added {$rows} rows in ".count($parsed).' section'.(count($parsed) === 1 ? '' : 's'))->send();
                            }),
                    ])
                    ->schema([
                        Repeater::make('specification_groups')->hiddenLabel()
                            ->defaultItems(0)->addActionLabel('Add section')->reorderable()->collapsible()
                            ->maxItems(Specifications::MAX_GROUPS)
                            ->itemLabel(fn (array $state): ?string => filled($state['title'] ?? null) ? $state['title'] : 'Section')
                            ->schema([
                                TextInput::make('title')->label('Section title')->placeholder('e.g. General specifications')->maxLength(Specifications::TITLE_MAX),
                                Repeater::make('rows')->hiddenLabel()
                                    ->table([
                                        TableColumn::make('Name'),
                                        TableColumn::make('Value'),
                                    ])
                                    ->defaultItems(1)->addActionLabel('Add spec row')->reorderable()
                                    ->maxItems(Specifications::MAX_ROWS)
                                    ->schema([
                                        TextInput::make('name')->placeholder('e.g. Material')->maxLength(Specifications::NAME_MAX),
                                        TextInput::make('value')->placeholder('e.g. 100% cotton')->maxLength(Specifications::VALUE_MAX),
                                    ]),
                            ]),
                    ]),

                Section::make('Product short description')->collapsible()->schema([
                    Textarea::make('short_description')->hiddenLabel()->maxLength(500)->rows(3)
                        ->placeholder('One or two sentences shown near the price and in search results.'),
                ]),

                // SEO & Google search suite, following the FlowTech reference (SeoSuite.tsx).
                Section::make('SEO & Google search suite')->icon(Heroicon::OutlinedGlobeAlt)->collapsible()
                    ->afterHeader([
                        Html::make(fn (Get $get, $livewire) => self::scoreBadges($get, self::productOf($livewire))),
                    ])
                    ->schema([
                        Group::make()->relationship('seo')->statePath('seo')->schema([
                            Tabs::make('SEO suite')->contained(false)->tabs([
                                Tab::make('SEO & Google snippet')->schema([
                                    Html::make(fn (Get $get) => self::serpPreview(
                                        (string) ($get('meta_title') ?: $get('../name')),
                                        (string) $get('../slug'),
                                        (string) ($get('meta_description') ?: $get('../short_description')),
                                    )),
                                    Group::make()->columns(2)->schema([
                                        TextInput::make('focus_keyphrase')->label('Focus keyphrase')->maxLength(191)->live(onBlur: true)
                                            ->placeholder('e.g. organic cotton baby romper')
                                            ->helperText('The main phrase buyers search for. The checks below use it.'),
                                        TagsInput::make('keyphrase_synonyms')->label('Synonyms / related keyphrases')->placeholder('Add and press Enter')->live(),
                                        TextInput::make('meta_title')->label('SEO title')->maxLength(191)->live(onBlur: true)->columnSpanFull()
                                            ->helperText('Leave empty to use the product name. About 60 characters show in Google.'),
                                        Textarea::make('meta_description')->label('Meta description')->maxLength(320)->rows(3)->live(onBlur: true)->columnSpanFull()
                                            ->helperText('120-160 characters work best.'),
                                    ]),
                                    Html::make(fn (Get $get, $livewire) => SeoChecklist::render(self::seoChecks($get, self::productOf($livewire)), 'SEO analysis')),
                                ]),
                                Tab::make('Readability')->schema([
                                    Html::make(fn (Get $get) => SeoChecklist::render(
                                        SeoChecklist::readability((string) $get('../description_html'), (string) $get('../short_description')),
                                        'Readability analysis',
                                    )),
                                ]),
                                Tab::make('Schema (JSON-LD)')->schema([
                                    Html::make(fn (Get $get, $livewire) => self::schemaPreview($get, self::productOf($livewire))),
                                ]),
                                Tab::make('Social card')->columns(2)->schema([
                                    TextInput::make('og_title')->label('Facebook / WhatsApp title')->maxLength(191)->live(onBlur: true)
                                        ->placeholder('Empty = SEO title'),
                                    Textarea::make('og_description')->label('Facebook / WhatsApp description')->maxLength(320)->rows(2)->live(onBlur: true)
                                        ->placeholder('Empty = meta description'),
                                    Html::make(fn (Get $get) => self::socialCard($get))->columnSpanFull(),
                                ]),
                                Tab::make('Advanced')->icon(Heroicon::OutlinedCog6Tooth)->columns(2)->schema([
                                    Select::make('robots')->label('Search engines')->options([
                                        'index,follow' => 'Show in Google (index)',
                                        'noindex,follow' => 'Hide from Google (noindex)',
                                        'noindex,nofollow' => 'Hide and do not follow links',
                                    ])->placeholder('Default: show in Google')->live(),
                                    TextInput::make('canonical_url')->label('Canonical URL (optional)')->url()->maxLength(500)
                                        ->helperText('Only when another page is the main version. Empty = this product\'s own URL.'),
                                    Toggle::make('cornerstone')->label('Cornerstone content')->live()
                                        ->helperText('Mark your most important products. The text length check then asks for 900+ words.'),
                                    TagsInput::make('meta_keywords')->label('Meta keywords')->placeholder('Add and press Enter')
                                        ->helperText('Google ignores this tag; other search engines and site search may use it.'),
                                ]),
                            ]),
                        ]),
                    ]),
            ]),

            Group::make()->columnSpan(1)->schema([
                Section::make('Publish')->schema([
                    Select::make('status')->options(self::enumOptions(ProductStatus::cases()))
                        ->required()->default(ProductStatus::Draft->value)
                        ->helperText('Publishing needs a category and at least one active variant.'),
                    Toggle::make('is_featured')->label('Featured'),
                    Toggle::make('is_returnable')->label('Returnable')->default(true)
                        ->helperText('Off = "Not returnable": customers can’t ask to return it.'),
                ]),

                Section::make('Product image')->description('Main image, shown first on the product page and in lists.')
                    ->schema([
                        MediaImageField::make('main_media_id')->label('Product image')->hiddenLabel()->emptyLabel('Set product image'),
                        TextInput::make('main_alt_text')->label('Alt text (optional)')->maxLength(191)
                            ->helperText('Describe the photo. Empty uses the product name.'),
                    ]),

                Section::make('Product gallery')->description('More photos, in order. Link a photo to a variant to show it when that variant is chosen.')
                    ->schema([
                        Repeater::make('gallery')->hiddenLabel()
                            // Pick several images in the media library grid at once; each becomes an item.
                            ->hintAction(Action::make('add_images')->label('Add gallery images')->icon(Heroicon::OutlinedPhoto)
                                ->modalHeading('Add gallery images')->modalSubmitActionLabel('Add')
                                ->schema([
                                    ModalTableSelect::make('media_ids')->label('Images')->multiple()->required()
                                        ->model(Media::class)
                                        ->tableConfiguration(MediaPickerTable::class)
                                        ->getOptionLabelsUsing(fn (array $values) => Media::query()->whereKey($values)->pluck('original_name', 'id')->all())
                                        ->selectAction(fn (Action $action) => $action->label('Choose from media library')
                                            ->modalHeading('Media library')->modalSubmitActionLabel('Add selected')->modalWidth(Width::SevenExtraLarge)),
                                ])
                                ->action(function (array $data, Repeater $component): void {
                                    $items = $component->getRawState();
                                    $have = array_map(fn ($i) => (int) ($i['media_id'] ?? 0), $items);
                                    $new = [];
                                    foreach ((array) $data['media_ids'] as $id) {
                                        if (! in_array((int) $id, $have, true)) {
                                            $uuid = $component->generateUuid() ?? (string) Str::uuid();
                                            $items[$uuid] = [];
                                            $new[$uuid] = (int) $id;
                                        }
                                    }
                                    $component->rawState($items);
                                    foreach ($new as $uuid => $id) {
                                        $component->getChildSchema($uuid)->fill(['media_id' => $id]);
                                    }
                                    $component->callAfterStateUpdated();
                                }))
                            ->defaultItems(0)->addActionLabel('Add one image')->reorderable()->grid(2)
                            ->schema([
                                MediaImageField::make('media_id')->label('Image')->hiddenLabel()->required()->emptyLabel('Set image')->compact(),
                                TextInput::make('alt_text')->label('Alt text')->placeholder('Optional')->maxLength(191),
                                Select::make('variant_id')->label('Variant (optional)')
                                    ->options(fn ($livewire) => ($product = method_exists($livewire, 'getRecord') ? $livewire->getRecord() : null) instanceof Product
                                        ? $product->variants()->pluck('sku', 'id')->all()
                                        : [])
                                    ->placeholder('All variants'),
                            ]),
                    ]),

                Section::make('Product categories')->schema([
                    Select::make('category_ids')->label('Categories')->multiple()
                        ->options(fn () => self::categoryOptions())->searchable()
                        ->createOptionForm(self::newCategoryForm())
                        ->createOptionUsing(fn (array $data): int => self::createCategory($data))
                        ->createOptionAction(fn (Action $action) => $action->label('Add new category')
                            ->visible(fn () => CategoryResource::canCreate())),
                    Select::make('primary_category_id')->label('Main category')
                        ->options(fn () => self::categoryOptions())->searchable()
                        ->helperText('Used for the breadcrumb and canonical URL.'),
                ]),

                Section::make('Brand')->schema([
                    Select::make('brand_id')->hiddenLabel()
                        ->options(fn () => Brand::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()->placeholder('No brand')
                        ->createOptionForm([TextInput::make('name')->label('Brand name')->required()->maxLength(120)])
                        ->createOptionUsing(fn (array $data): int => self::createBrand((string) $data['name']))
                        ->createOptionAction(fn (Action $action) => $action->label('Add new brand')
                            ->visible(fn () => auth()->user()?->can('create', Brand::class) ?? false)),
                ]),

                Section::make('Product tags')->schema([
                    TagsInput::make('tag_names')->hiddenLabel()->placeholder('Type a tag and press Enter')
                        ->suggestions(fn () => ProductTag::query()->orderBy('name')->limit(200)->pluck('name')->all())
                        ->helperText('Help staff and site search group products. Tags have no pages of their own.'),
                ]),
            ]),
        ]);
    }

    private static function linkSelect(ProductLinkType $type): Select
    {
        return Select::make('links.'.$type->value)->label($type->label())->helperText($type->hint())
            ->multiple()->searchable()->maxItems(ProductMerchandising::MAX_LINKS_PER_TYPE)
            ->getSearchResultsUsing(fn (string $search, ?Model $record) => Product::query()
                ->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))
                ->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('product_code', 'like', '%'.$search.'%'))
                ->orderBy('name')->limit(30)->pluck('name', 'id')->all())
            ->getOptionLabelsUsing(fn (array $values) => Product::query()->whereKey($values)->pluck('name', 'id')->all());
    }

    /** @return list<mixed> */
    private static function newCategoryForm(): array
    {
        return [
            TextInput::make('name')->label('Category name')->required()->maxLength(191),
            Select::make('parent_id')->label('Parent category')->placeholder('None (top level)')
                ->options(fn () => Category::query()->where('depth', '<', Category::MAX_DEPTH)->orderBy('path')->pluck('path', 'id')->all())->searchable(),
        ];
    }

    private static function createCategory(array $data): int
    {
        abort_unless(CategoryResource::canCreate(), 403);
        try {
            return app(CategoryService::class)->create([
                'name' => (string) $data['name'],
                'parent_id' => filled($data['parent_id'] ?? null) ? (int) $data['parent_id'] : null,
            ])->id;
        } catch (CategoryRuleViolation $e) {
            throw ValidationException::withMessages(['name' => $e->getMessage()]);
        }
    }

    private static function createBrand(string $name): int
    {
        Gate::authorize('create', Brand::class);
        $name = trim($name);
        $base = Str::slug($name) ?: 'brand';
        $slug = $base;
        for ($i = 2; Brand::query()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return Brand::query()->create(['name' => $name, 'slug' => $slug, 'is_active' => true])->id;
    }

    /** Google result preview (escaped; same title/description rules as the storefront). */
    /**
     * Inputs for the SEO analysis from the live form state. $get is scoped to the "seo" group
     * inside the suite, or to the form root in the section header.
     *
     * @return list<array{id: string, level: string, label: string, text: string}>
     */
    private static function seoChecks(Get $get, ?Product $record, string $root = '../'): array
    {
        $seo = $root === '' ? 'seo.' : '';
        $altText = (string) $get($root.'main_alt_text');
        if ($altText === '' && filled($get($root.'main_media_id'))) {
            $altText = (string) Media::query()->whereKey((int) $get($root.'main_media_id'))->value('alt_text');
        }

        return SeoChecklist::analyse([
            'name' => (string) $get($root.'name'),
            'seo_title' => (string) $get($seo.'meta_title'),
            'seo_description' => (string) $get($seo.'meta_description'),
            'short_description' => (string) $get($root.'short_description'),
            'description_html' => (string) $get($root.'description_html'),
            'slug' => (string) $get($root.'slug'),
            'focus_keyphrase' => (string) $get($seo.'focus_keyphrase'),
            'synonyms' => array_values(array_filter((array) $get($seo.'keyphrase_synonyms'), 'is_string')),
            'cornerstone' => (bool) $get($seo.'cornerstone'),
            'image_alt' => $altText !== '' ? $altText : (string) $get($root.'name'),
            'has_image' => filled($get($root.'main_media_id')) || filled($get($root.'gallery')),
            'has_price' => filled($get($root.'variant_regular_price')) || ($record?->variants()->where('is_active', true)->exists() ?? false),
            'spec_count' => count((array) $get($root.'descriptive_value_ids')),
            'faq_count' => count((array) $get($root.'faqs')),
            'noindex' => str_contains((string) $get($seo.'robots'), 'noindex'),
            'site_host' => (string) parse_url((string) config('store.storefront_url'), PHP_URL_HOST),
        ]);
    }

    private static function productOf(mixed $livewire): ?Product
    {
        $record = method_exists($livewire, 'getRecord') ? $livewire->getRecord() : null;

        return $record instanceof Product ? $record : null;
    }

    private static function scoreBadges(Get $get, ?Product $record): HtmlString
    {
        $seo = SeoChecklist::score(self::seoChecks($get, $record, ''));
        $read = SeoChecklist::score(SeoChecklist::readability((string) $get('description_html'), (string) $get('short_description')));

        return new HtmlString('<span style="display:inline-flex;gap:.4rem">'
            .SeoChecklist::badge("SEO: {$seo}/100", $seo)
            .SeoChecklist::badge('Readability: '.SeoChecklist::scoreLabel($read)['label']." ({$read}/100)", $read)
            .'</span>');
    }

    /** Preview of the Product JSON-LD the storefront outputs (prices are checked server-side there). */
    private static function schemaPreview(Get $get, ?Product $record): HtmlString
    {
        $base = rtrim((string) config('store.storefront_url'), '/');
        $variant = $record?->variants()->where('is_active', true)->first();
        $price = $variant?->currentPrice() ?? (filled($get('../variant_regular_price')) ? (int) round((float) $get('../variant_regular_price') * 100) : null);
        $image = filled($get('../main_media_id')) ? Media::query()->find((int) $get('../main_media_id'))?->url() : null;
        $data = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => (string) $get('../name'),
            'url' => $base.'/'.$get('../slug').'/',
            'image' => $image ? [$image] : null,
            'description' => (string) ($get('../short_description') ?: null),
            'sku' => $variant?->sku,
            'offers' => $price === null ? null : [
                '@type' => 'Offer',
                'price' => number_format($price / 100, 2, '.', ''),
                'priceCurrency' => (string) config('store.currency', 'BDT'),
                'availability' => 'https://schema.org/'.(($variant?->stock_status->value ?? 'in_stock') === 'in_stock' ? 'InStock' : 'OutOfStock'),
            ],
        ]);

        return new HtmlString('<p style="font-size:.8rem;opacity:.7;margin-bottom:.5rem">Structured data for Google. Ratings are added only from approved reviews; FAQ data comes from the FAQ box.</p>'
            .'<pre style="font-size:.75rem;line-height:1.4;overflow:auto;max-height:22rem;border-radius:.5rem;padding:.75rem;background:rgba(127,127,127,.08)">'
            .e((string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)).'</pre>');
    }

    private static function socialCard(Get $get): HtmlString
    {
        $title = (string) ($get('og_title') ?: $get('meta_title') ?: $get('../name'));
        $desc = Str::limit(strip_tags((string) ($get('og_description') ?: $get('meta_description') ?: $get('../short_description'))), 120);
        $host = (string) parse_url((string) config('store.storefront_url'), PHP_URL_HOST);
        $image = filled($get('../main_media_id')) ? Media::query()->find((int) $get('../main_media_id'))?->url() : null;

        return new HtmlString('<div aria-label="Social share preview" style="max-width:30rem;border:1px solid rgba(127,127,127,.25);border-radius:.5rem;overflow:hidden">'
            .($image ? '<img src="'.e($image).'" alt="" style="width:100%;aspect-ratio:1.91/1;object-fit:cover">' : '<div style="aspect-ratio:1.91/1;background:rgba(127,127,127,.12);display:flex;align-items:center;justify-content:center;font-size:.8rem;opacity:.6">Main product image appears here</div>')
            .'<div style="padding:.6rem .8rem;background:rgba(127,127,127,.06)"><p style="font-size:.7rem;text-transform:uppercase;opacity:.6">'.e($host).'</p>'
            .'<p style="font-weight:600">'.e(Str::limit($title, 80)).'</p><p style="font-size:.8rem;opacity:.75">'.e($desc).'</p></div></div>');
    }

    private static function serpPreview(string $title, string $slug, string $description): HtmlString
    {
        $site = (string) config('store.name');
        $url = rtrim((string) config('store.storefront_url'), '/').'/'.($slug !== '' ? $slug.'/' : '');
        $title = Str::limit(trim($title) !== '' ? trim($title).' | '.$site : $site, 65);
        $description = Str::limit(trim(strip_tags($description)), 160) ?: 'Add a meta description or short description.';

        // Inline styles: the admin's CSS build doesn't include arbitrary utility classes.
        return new HtmlString('<div aria-label="Google preview" style="border:1px solid rgba(128,128,128,.3);border-radius:.5rem;padding:.75rem 1rem;font-family:arial,sans-serif">'
            .'<p style="font-size:.8rem;color:var(--bb-serp-url);margin:0">'.e($url).'</p>'
            .'<p style="font-size:1.15rem;color:var(--bb-serp-title);margin:.15rem 0">'.e($title).'</p>'
            .'<p style="font-size:.85rem;color:var(--bb-serp-url);margin:0">'.e($description).'</p></div>');
    }

    /**
     * @param  list<ProductType|ProductStatus|StockStatus>  $cases
     * @return array<string, string>
     */
    public static function enumOptions(array $cases): array
    {
        $options = [];
        foreach ($cases as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /** @return array<int, string> */
    private static function categoryOptions(): array
    {
        return Category::query()->orderBy('path')->pluck('path', 'id')->all();
    }

    /** @return array<string, array<int, string>> attribute name => [value id => label] */
    private static function descriptiveValueOptions(): array
    {
        $options = [];
        AttributeValue::query()
            ->with('attribute')
            ->whereHas('attribute', fn ($q) => $q->where('is_variation', false))
            ->orderBy('sort_order')
            ->get()
            ->each(function (AttributeValue $value) use (&$options) {
                $options[$value->attribute->name][$value->id] = $value->label;
            });
        ksort($options);

        return $options;
    }

    /** @return array<int, string> variants of non-bundle products */
    private static function componentOptions(): array
    {
        return ProductVariant::query()
            ->with('product:id,name,type')
            ->whereHas('product', fn ($q) => $q->where('type', '!=', ProductType::Bundle->value))
            ->orderBy('sku')
            ->limit(500)
            ->get()
            ->mapWithKeys(fn (ProductVariant $v) => [$v->id => $v->product->name.' — '.$v->sku])
            ->all();
    }
}
