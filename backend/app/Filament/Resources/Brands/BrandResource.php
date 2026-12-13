<?php

namespace App\Filament\Resources\Brands;

use App\Domain\Catalog\Models\Brand;
use App\Filament\Resources\Brands\Pages\ManageBrands;
use App\Filament\Support\SlugField;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class BrandResource extends Resource
{
    protected static ?string $model = Brand::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            SlugField::source('name'),
            SlugField::slug()->unique(ignoreRecord: true),
            FileUpload::make('logo_path')->label('Logo')
                ->image()->disk('public')->directory('brands')->visibility('public')
                ->maxSize(1024)->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp']),
            TextInput::make('sort_order')->numeric()->integer()->default(0),
            Toggle::make('is_active')->label('Visible on the store')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                ImageColumn::make('logo_path')->label('')->disk('public')->height(32),
                TextColumn::make('name')->searchable()->sortable()->description(fn (Brand $b) => $b->slug),
                TextColumn::make('sort_order')->label('Order')->sortable(),
                IconColumn::make('is_active')->label('Visible')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->modalDescription('Products of this brand will show no brand.'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBrands::route('/')];
    }
}
