<?php

namespace App\Filament\Pages\Appearance;

use App\Domain\Appearance\Services\ThemeRegistry;
use App\Domain\Appearance\Support\Menus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\Models\Page;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;

/**
 * Appearance → Menus: one tab per location; items nest up to 3 levels
 * (drag to reorder, add a sub-item inside an item). Saved to the draft.
 */
class MenusPage extends AppearancePage
{
    protected static ?string $slug = 'appearance/menus';

    protected static ?string $title = 'Menus';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBars3;

    protected static ?int $navigationSort = 5;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->afterDraftChanged();
    }

    protected function afterDraftChanged(): void
    {
        $this->form->fill($this->service()->draftData()['menus']);
    }

    public function form(Schema $schema): Schema
    {
        $styles = app(ThemeRegistry::class)->options($this->service()->draftData()['theme'], 'menu_styles');
        $tabs = [];
        foreach (Menus::LOCATIONS as $location => [$label, $hasStyle]) {
            $tabs[] = Tab::make($label)->schema(array_values(array_filter([
                Toggle::make("{$location}.active")->label('Show this menu'),
                str_starts_with($location, 'footer') ? TextInput::make("{$location}.title")->label('Column heading')->maxLength(60) : null,
                $hasStyle ? Select::make("{$location}.style")->label('Style')->options($styles)->placeholder('Theme default') : null,
                $this->itemsRepeater("{$location}.items", 1),
            ])));
        }

        return $schema->components([Tabs::make('Locations')->tabs($tabs)])->statePath('data');
    }

    private function itemsRepeater(string $name, int $depth): Repeater
    {
        $fields = [
            Select::make('type')->options(Menus::TYPES)->required()->default('category')->live(),
            Select::make('target_id')->label(fn (Get $get) => Menus::TYPES[$get('type')] ?? 'Target')
                ->visible(fn (Get $get) => in_array($get('type'), ['category', 'product', 'page'], true))
                ->required(fn (Get $get) => in_array($get('type'), ['category', 'product', 'page'], true))
                ->searchable()
                ->options(fn (Get $get) => match ($get('type')) {
                    'category' => Category::query()->orderBy('path')->pluck('path', 'id')->all(),
                    'page' => Page::query()->orderBy('title')->pluck('title', 'id')->all(),
                    default => Product::query()->latest('id')->limit(50)->pluck('name', 'id')->all(),
                })
                ->getSearchResultsUsing(fn (string $search, Get $get) => match ($get('type')) {
                    'product' => Product::query()->where('name', 'like', '%'.$search.'%')->limit(50)->pluck('name', 'id')->all(),
                    'page' => Page::query()->where('title', 'like', '%'.$search.'%')->limit(50)->pluck('title', 'id')->all(),
                    default => Category::query()->where('path', 'like', '%'.$search.'%')->limit(50)->pluck('path', 'id')->all(),
                })
                ->getOptionLabelUsing(fn ($value, Get $get) => match ($get('type')) {
                    'product' => Product::query()->whereKey($value)->value('name'),
                    'page' => Page::query()->whereKey($value)->value('title'),
                    default => Category::query()->whereKey($value)->value('path'),
                }),
            TextInput::make('url')->label('Link')->placeholder('/offers/ or https://…')->maxLength(500)
                ->visible(fn (Get $get) => $get('type') === 'custom')->required(fn (Get $get) => $get('type') === 'custom'),
            TextInput::make('label')->maxLength(60)
                ->placeholder(fn (Get $get) => $get('type') === 'custom' ? '' : 'Leave empty to use the name')
                ->required(fn (Get $get) => $get('type') === 'custom'),
            Toggle::make('include_children')->label('Also show its sub-categories')->visible(fn (Get $get) => $get('type') === 'category'),
            Toggle::make('new_tab')->label('Open in a new tab'),
        ];
        if ($depth < Menus::MAX_DEPTH) {
            $fields[] = $this->itemsRepeater('children', $depth + 1)->label($depth === 1 ? 'Sub-items' : 'Sub-sub-items')->columnSpanFull();
        }

        return Repeater::make($name)->label($depth === 1 ? 'Links' : null)
            ->schema($fields)->columns(3)
            ->defaultItems(0)->reorderable()->collapsible()->cloneable()
            ->itemLabel(fn (array $state): ?string => ($state['label'] ?? null) ?: (Menus::TYPES[$state['type'] ?? ''] ?? null))
            ->addActionLabel($depth === 1 ? 'Add link' : 'Add sub-link');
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
            $this->guard(fn () => $this->service()->saveMenus($data, $this->actor()));
        } catch (Halt) {
            return; // the error is already shown as a notification
        }
        Notification::make()->success()->title('Menus saved to draft')->body('Publish to make them live.')->send();
    }
}
