<?php

namespace App\Filament\Resources\AttributeSets;

use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\AttributeSet;
use App\Filament\Resources\AttributeSets\Pages\CreateAttributeSet;
use App\Filament\Resources\AttributeSets\Pages\EditAttributeSet;
use App\Filament\Resources\AttributeSets\Pages\ListAttributeSets;
use App\Filament\Support\SlugField;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class AttributeSetResource extends Resource
{
    protected static ?string $model = AttributeSet::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 40;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Attribute set')->columns(2)
                ->description('A group of attributes for one kind of product, e.g. "Baby clothing" or "Book". Choose it on a category; products in that category show these attributes.')
                ->schema([
                    SlugField::source('name'),
                    SlugField::slug()->unique(ignoreRecord: true)->helperText('Internal identifier.'),
                ]),
            Section::make('Attributes')->schema([
                Repeater::make('items')->relationship()
                    ->defaultItems(0)
                    ->orderColumn('sort_order')
                    ->reorderable()
                    ->addActionLabel('Add attribute')
                    ->columns(3)
                    ->schema([
                        Select::make('attribute_id')->label('Attribute')
                            ->options(fn () => Attribute::query()->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all())
                            ->required()->searchable()->distinct(),
                        Toggle::make('show_on_card')->label('Show on product cards'),
                        Toggle::make('show_in_specs')->label('Show in specifications')->default(true),
                    ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('items_count')->counts('items')->label('Attributes'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAttributeSets::route('/'),
            'create' => CreateAttributeSet::route('/create'),
            'edit' => EditAttributeSet::route('/{record}/edit'),
        ];
    }
}
