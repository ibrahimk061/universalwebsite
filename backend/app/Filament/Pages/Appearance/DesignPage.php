<?php

namespace App\Filament\Pages\Appearance;

use App\Domain\Appearance\Services\AppearanceService;
use App\Domain\Appearance\Services\ThemeRegistry;
use App\Filament\Support\MediaPicker;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;

/** Appearance → Design: colours (with WCAG check), fonts, logo, styles. Saved to the draft. */
class DesignPage extends AppearancePage
{
    protected static ?string $slug = 'appearance/design';

    protected static ?string $title = 'Design';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static ?int $navigationSort = 3;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->afterDraftChanged();
    }

    protected function afterDraftChanged(): void
    {
        $this->form->fill($this->service()->draftData()['design']);
    }

    public function form(Schema $schema): Schema
    {
        $draft = $this->service()->draftData();
        $theme = $draft['theme'];
        $registry = app(ThemeRegistry::class);
        $labels = [
            'primary' => 'Primary (buttons, links, prices)', 'secondary' => 'Secondary', 'accent' => 'Accent (badges)',
            'background' => 'Page background', 'surface' => 'Cards and panels', 'text' => 'Text', 'muted' => 'Secondary text',
            'success' => 'Success', 'warning' => 'Warning', 'danger' => 'Error',
        ];
        $colors = [];
        foreach (AppearanceService::COLOR_KEYS as $key) {
            $colors[] = ColorPicker::make('colors.'.$key)->label($labels[$key])->hex()->required()
                ->regex('/^#[0-9a-fA-F]{6}$/');
        }
        $image = fn (string $name, string $label) => MediaPicker::make($name)->label($label);

        return $schema->components([
            Section::make('Colours')
                ->description('Text and buttons must stay readable. Combinations below the WCAG AA contrast level are flagged when you save.')
                ->schema($colors)->columns(2),
            Section::make('Fonts and shape')->schema([
                Select::make('fonts.heading')->label('Heading font')->options(ThemeRegistry::FONTS)->required(),
                Select::make('fonts.body')->label('Body font')->options(ThemeRegistry::FONTS)->required(),
                Select::make('radius')->label('Corners')->options(ThemeRegistry::RADII)->required(),
                Select::make('button_style')->label('Buttons')->options(ThemeRegistry::BUTTON_STYLES)->required(),
            ])->columns(2),
            Section::make('Layout styles')->description('Styles offered by the active theme.')->schema([
                Select::make('header_style')->label('Header')->options($registry->options($theme, 'header_styles'))->required(),
                Select::make('header_color')->label('Header colour')->options(AppearanceService::HEADER_COLORS)->default('light')->required(),
                Toggle::make('header_sticky')->label('Keep the header visible while scrolling (sticky)'),
                Select::make('menu_style')->label('Main menu')->options($registry->options($theme, 'menu_styles'))->required(),
                Select::make('product_card_style')->label('Product cards')->options($registry->options($theme, 'product_card_styles'))->required(),
                Select::make('footer_style')->label('Footer')->options($registry->options($theme, 'footer_styles'))->required()
                    ->helperText('Columns: widget and menu columns. Brand: logo and first widget area in a wide first column. Centred: everything centred. Minimal: one centred row.'),
                Select::make('footer_color')->label('Footer colour')->options(AppearanceService::FOOTER_COLORS)->default('light')->required(),
                Select::make('dark_mode')->label('Dark mode on the store')->options(AppearanceService::DARK_MODES)->default('switch')->required()
                    ->helperText('Dark colours are made from your theme colours automatically. The sun/moon button sits in the header.'),
            ])->columns(2),
            Section::make('Logo and icon')->schema([
                $image('logo_media_id', 'Logo'),
                $image('mobile_logo_media_id', 'Mobile logo (optional)'),
                $image('dark_logo_media_id', 'Logo for dark mode (optional)'),
                $image('favicon_media_id', 'Favicon (square, at least 48×48)'),
            ])->columns(2)->description('Use a transparent PNG. The dark-mode logo is shown when visitors switch to dark mode; without it the normal logo is used.'),
            Section::make('Homepage in search results')
                ->description('What Google shows for your homepage. Leave the title empty to use the store name.')
                ->schema([
                    TextInput::make('home_seo_title')->label('Homepage title')->maxLength(70)
                        ->helperText('Up to 70 characters, e.g. the store name and what you sell.'),
                    Textarea::make('home_seo_description')->label('Homepage description')->rows(3)->maxLength(160)
                        ->helperText('Up to 160 characters: a short, honest summary of the store.'),
                ]),
        ])->statePath('data');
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
            $issues = $this->guard(fn () => $this->service()->saveDesign($data, $this->actor()), asFieldErrors: true);
        } catch (Halt) {
            return;
        }

        if ($issues !== []) {
            Notification::make()->warning()->title('Saved, but some colours are hard to read')
                ->body(implode("\n", $issues))->persistent()->send();

            return;
        }
        Notification::make()->success()->title('Design saved to draft')->body('Publish to make it live.')->send();
    }
}
