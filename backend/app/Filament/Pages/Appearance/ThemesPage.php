<?php

namespace App\Filament\Pages\Appearance;

use App\Domain\Appearance\Services\ThemeRegistry;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Appearance → Themes: installed themes; activating one changes the draft only. */
class ThemesPage extends AppearancePage
{
    protected static ?string $slug = 'appearance/themes';

    protected static ?string $title = 'Themes';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaintBrush;

    protected static ?int $navigationSort = 2;

    public function content(Schema $schema): Schema
    {
        $registry = app(ThemeRegistry::class);
        $draftTheme = $this->service()->draftData()['theme'];
        $liveTheme = $this->service()->live()['theme'];
        $cards = [];
        foreach ($registry->all() as $id => $theme) {
            $badges = array_filter([
                $id === $liveTheme ? 'Live' : null,
                $id === $draftTheme && $id !== $liveTheme ? 'In draft' : null,
            ]);
            $cards[] = Section::make($theme['name'])
                ->description($badges === [] ? 'Installed' : implode(' · ', $badges))
                ->schema([
                    Text::make((string) ($theme['description'] ?? '')),
                    Text::make('For: '.implode(', ', (array) ($theme['industries'] ?? [])))->color('gray'),
                    Actions::make([
                        Action::make('activate_'.$id)->label('Use this theme')
                            ->visible($id !== $draftTheme)
                            ->schema([
                                Radio::make('mode')->label('Layout')->required()->default('keep')->options([
                                    'keep' => 'Keep my colours, fonts, menus and sections (only the theme changes)',
                                    'preset' => 'Apply the theme\'s own look (my current design is saved as a backup)',
                                ]),
                            ])
                            ->action(function (array $data) use ($id) {
                                $this->guard(fn () => $this->service()->activateTheme($id, ($data['mode'] ?? 'keep') === 'preset', $this->actor()));
                                Notification::make()->success()->title('Theme changed in the draft')->body('Preview it, then Publish.')->send();
                            }),
                    ]),
                ]);
        }

        return $schema->components([
            Text::make('Themes are installed by the developers. Switching never deletes products, orders, pages or menus, and nothing changes on the storefront until you publish.'),
            Grid::make(2)->schema($cards),
        ]);
    }
}
