<?php

namespace App\Filament\Resources\Attributes;

use App\Domain\Catalog\Enums\AttributeDisplay;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Routing\Services\SlugRegistry;
use App\Filament\Resources\Attributes\Pages\CreateAttribute;
use App\Filament\Resources\Attributes\Pages\EditAttribute;
use App\Filament\Resources\Attributes\Pages\ListAttributes;
use App\Filament\Support\SlugField;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class AttributeResource extends Resource
{
    protected static ?string $model = Attribute::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Attribute')->columns(2)->schema([
                SlugField::source('name'),
                SlugField::slug()->unique(ignoreRecord: true)
                    ->helperText('Used in filter links, e.g. ?attr[size]=0-3m.'),
                Select::make('display_type')->options(AttributeDisplay::options())->required()->default('select')->live(),
                TextInput::make('sort_order')->numeric()->integer()->default(0),
                Toggle::make('is_variation')->label('Creates variants')
                    ->helperText('On for size, colour, pack size: each combination becomes a variant with its own SKU and price.'),
                Toggle::make('is_filterable')->label('Show as a filter on category pages'),
            ]),
            Section::make('Values')->schema([
                Repeater::make('values')->relationship()
                    ->defaultItems(0)
                    ->orderColumn('sort_order')
                    ->reorderable()
                    ->addActionLabel('Add value')
                    ->columns(3)
                    ->itemLabel(fn (array $state): ?string => $state['label'] ?? null)
                    ->schema([
                        SlugField::source('label', 'Label'),
                        TextInput::make('slug')->required()->maxLength(SlugRegistry::MAX_LENGTH)
                            ->regex(SlugRegistry::PATTERN)->distinct(),
                        ColorPicker::make('swatch_hex')->label('Swatch colour')->hex()
                            ->regex('/^#[0-9a-fA-F]{6}$/')
                            ->visible(fn (Get $get) => $get('../../display_type') === AttributeDisplay::Swatch->value),
                    ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->description(fn (Attribute $a) => $a->slug),
                TextColumn::make('display_type')->label('Display')->formatStateUsing(fn (AttributeDisplay $state) => $state->label()),
                IconColumn::make('is_variation')->label('Variants')->boolean(),
                IconColumn::make('is_filterable')->label('Filter')->boolean(),
                TextColumn::make('values_count')->counts('values')->label('Values'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAttributes::route('/'),
            'create' => CreateAttribute::route('/create'),
            'edit' => EditAttribute::route('/{record}/edit'),
        ];
    }
}
