<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Enums\StockStatus;
use App\Domain\Catalog\Models\AttributeValue;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Content\Models\SeoMetadata;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Media\Models\Media;
use App\Domain\Routing\Services\SlugRegistry;
use App\Domain\Shipping\Models\ShippingClass;
use App\Domain\Tax\Models\VatRate;
use App\Filament\Resources\Categories\Schemas\CategoryForm;
use App\Filament\Support\MediaOptions;
use App\Filament\Support\MoneyInput;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        $isType = fn (ProductType ...$types) => fn (Get $get): bool => in_array(
            $get('type') instanceof ProductType ? $get('type') : ProductType::tryFrom((string) $get('type')),
            $types,
            true,
        );

        return $schema->components([
            Tabs::make('Product')->columnSpanFull()->persistTabInQueryString()->tabs([
                Tab::make('General')->columns(2)->schema([
                    Select::make('type')->options(self::enumOptions(ProductType::cases()))
                        ->required()->default(ProductType::Simple->value)->live()
                        ->disabledOn('edit')->dehydrated(fn (string $operation) => $operation === 'create')
                        ->helperText('Cannot be changed later.'),
                    Select::make('status')->options(self::enumOptions(ProductStatus::cases()))
                        ->required()->default(ProductStatus::Draft->value)
                        ->helperText('Publishing needs a category and at least one active variant.'),
                    TextInput::make('name')->required()->maxLength(191)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Get $get, Set $set, ?string $state, string $operation) {
                            if ($operation === 'create' && blank($get('slug'))) {
                                $set('slug', SlugRegistry::suggest((string) $state));
                            }
                        }),
                    TextInput::make('slug')->label('URL slug')->required()->maxLength(SlugRegistry::MAX_LENGTH)
                        ->regex(SlugRegistry::PATTERN)
                        ->helperText('Product URL is /slug/. Changing it adds a 301 redirect.'),
                    TextInput::make('product_code')->required()->maxLength(48)
                        ->regex('/^[A-Za-z0-9][A-Za-z0-9\-_]*$/')
                        ->helperText('Your internal code, e.g. BB-RMP-001. Generated SKUs start with it.'),
                    Select::make('brand_id')->label('Brand')
                        ->options(fn () => Brand::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable(),
                    Select::make('vat_rate_id')->label('VAT rate')
                        ->options(fn () => VatRate::query()->where('is_active', true)->orderBy('sort_order')->get()
                            ->mapWithKeys(fn (VatRate $r) => [$r->id => $r->label()])->all())
                        ->placeholder('Store default')
                        ->disabled(fn () => ! (auth()->user()?->can(Permission::PricesManage->value) ?? false))
                        ->helperText('Prices are without VAT; this rate is added at checkout.'),
                    Select::make('category_ids')->label('Categories')->multiple()
                        ->options(fn () => self::categoryOptions())->searchable(),
                    Select::make('primary_category_id')->label('Main category')
                        ->options(fn () => self::categoryOptions())->searchable()
                        ->helperText('Used for the breadcrumb and canonical URL.'),
                    Toggle::make('is_featured')->label('Featured'),
                    Toggle::make('is_returnable')->label('Returnable')->default(true)
                        ->helperText('Off = "Not returnable": customers can’t ask to return it.'),
                ]),

                Tab::make('Price')->columns(2)
                    ->visible(fn (Get $get, string $operation) => $operation === 'create'
                        && $isType(ProductType::Simple, ProductType::Bundle)($get))
                    ->schema([
                        TextInput::make('variant_sku')->label('SKU')->maxLength(64)
                            ->helperText('Leave empty to use the product code.'),
                        TextInput::make('variant_barcode')->label('Barcode')->maxLength(64),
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

                Tab::make('Bundle contents')->visible($isType(ProductType::Bundle))->schema([
                    Repeater::make('bundle_items')->label('What is inside')
                        ->defaultItems(0)->addActionLabel('Add item')->columns(2)
                        ->schema([
                            Select::make('component_variant_id')->label('Product')
                                ->options(fn () => self::componentOptions())->searchable()->required()->distinct(),
                            TextInput::make('quantity')->numeric()->integer()->minValue(1)->maxValue(99)->default(1)->required(),
                        ]),
                ]),

                Tab::make('Images')->schema([
                    Repeater::make('images')->relationship()
                        ->defaultItems(0)->addActionLabel('Add image from media library')
                        ->orderColumn('sort_order')->reorderable()->collapsible()
                        ->columns(2)
                        ->helperText('Pick images from the media library (upload them under Media → Media library). The first image is the main image.')
                        ->schema([
                            Select::make('folder')->label('Folder')
                                ->options(fn () => MediaOptions::folders(withNone: true))
                                ->placeholder('All folders')->live()->dehydrated(false)
                                ->afterStateHydrated(function (Select $component, Get $get) {
                                    $folderId = Media::query()->whereKey($get('media_id'))->value('folder_id');
                                    $component->state($folderId === null ? null : (string) $folderId);
                                }),
                            Select::make('media_id')->label('Image')->required()->searchable()->allowHtml()
                                ->options(fn (Get $get) => MediaOptions::images($get('folder')))
                                ->getOptionLabelUsing(fn ($value) => ($m = Media::query()->find($value)) ? MediaOptions::label($m) : null),
                            TextInput::make('alt_text')->label('Alt text (optional)')->maxLength(191)
                                ->helperText('Leave empty to use the image\'s default alt text.'),
                            Select::make('variant_id')->label('Variant (optional)')
                                // $record here is the repeater item; the product is the page's record.
                                ->options(fn ($livewire) => ($product = method_exists($livewire, 'getRecord') ? $livewire->getRecord() : null) instanceof Product
                                    ? $product->variants()->pluck('sku', 'id')->all()
                                    : [])
                                ->placeholder('All variants'),
                        ]),
                ]),

                Tab::make('Description')->schema([
                    Textarea::make('short_description')->maxLength(500)->rows(2),
                    RichEditor::make('description_html')->label('Description')
                        ->toolbarButtons(CategoryForm::TOOLBAR)->fileAttachments(false),
                    TagsInput::make('key_features')->placeholder('Add a feature and press Enter'),
                    Textarea::make('care_instructions')->rows(3),
                    TextInput::make('age_guidance')->maxLength(191)->placeholder('e.g. 0–6 months'),
                ]),

                Tab::make('Attributes')->schema([
                    Select::make('descriptive_value_ids')->label('Product details')->multiple()
                        ->options(fn () => self::descriptiveValueOptions())->searchable()
                        ->helperText('Details like Material: Cotton. Variant attributes (size, colour) are set on the Variants table.'),
                ]),

                Tab::make('Page content')->schema([
                    RichEditor::make('intro_html')->label('Top intro')->toolbarButtons(CategoryForm::TOOLBAR)->fileAttachments(false),
                    RichEditor::make('bottom_content_html')->label('Bottom content')->toolbarButtons(CategoryForm::TOOLBAR)->fileAttachments(false),
                    RichEditor::make('shipping_return_html')->label('Shipping & Return tab (optional)')
                        ->helperText('Only if this product differs. Empty shows the store-wide page chosen in Settings → Business settings.')
                        ->toolbarButtons(CategoryForm::TOOLBAR)->fileAttachments(false),
                    RichEditor::make('warranty_html')->label('Warranty & After Sales Support tab (optional)')
                        ->helperText('Write only the warranty the supplier really gives. Empty shows the store-wide page.')
                        ->toolbarButtons(CategoryForm::TOOLBAR)->fileAttachments(false),
                    Repeater::make('faqs')->label('FAQ')->relationship()
                        ->defaultItems(0)->addActionLabel('Add question')
                        ->orderColumn('sort_order')->reorderable()->collapsible()
                        ->itemLabel(fn (array $state): ?string => $state['question'] ?? null)
                        ->schema([
                            TextInput::make('question')->required()->maxLength(255),
                            RichEditor::make('answer_html')->label('Answer')->required()
                                ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList']])->fileAttachments(false),
                            Toggle::make('is_active')->label('Show')->default(true),
                        ]),
                ]),

                Tab::make('Shipping')->columns(4)->schema([
                    Select::make('shipping_class_id')->label('Shipping class')->columnSpanFull()
                        ->options(fn () => ShippingClass::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->placeholder('No class')
                        ->helperText('Delivery options charged "per shipping class" use this class\'s rate.'),
                    TextInput::make('weight_grams')->label('Weight (g)')->numeric()->integer()->minValue(0),
                    TextInput::make('length_mm')->label('Length (mm)')->numeric()->integer()->minValue(0),
                    TextInput::make('width_mm')->label('Width (mm)')->numeric()->integer()->minValue(0),
                    TextInput::make('height_mm')->label('Height (mm)')->numeric()->integer()->minValue(0),
                ]),

                Tab::make('SEO')->schema([
                    Group::make()->relationship('seo')->schema([
                        TextInput::make('meta_title')->maxLength(191)->helperText('Leave empty to use the product name.'),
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
