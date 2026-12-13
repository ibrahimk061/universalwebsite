<?php

namespace App\Filament\Pages\Appearance;

use App\Domain\Appearance\Support\Banners;
use App\Domain\Media\Models\Media;
use App\Filament\Support\MediaOptions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;

/** Appearance → Banners: popup and top-bar promos with schedule and frequency cap. */
class BannersPage extends AppearancePage
{
    protected static ?string $slug = 'appearance/banners';

    protected static ?string $title = 'Banners';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?int $navigationSort = 8;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->afterDraftChanged();
    }

    protected function afterDraftChanged(): void
    {
        $this->form->fill(['banners' => $this->service()->draftData()['banners']]);
    }

    public function form(Schema $schema): Schema
    {
        $tz = (string) config('store.display_timezone');
        $image = fn (string $name, string $label) => Select::make($name)->label($label)->searchable()->allowHtml()
            ->options(fn () => MediaOptions::images(null))
            ->getOptionLabelUsing(fn ($value) => ($m = Media::query()->find($value)) ? MediaOptions::label($m) : null);

        return $schema->components([
            Repeater::make('banners')->hiddenLabel()->schema([
                Hidden::make('id'),
                Toggle::make('enabled')->label('Show')->default(true)->inline(false),
                TextInput::make('name')->label('Name (for staff)')->required()->maxLength(80),
                Select::make('kind')->options(Banners::KINDS)->required()->default('popup')->live(),
                TextInput::make('text')->maxLength(150)->required(fn (Get $get) => $get('kind') === 'top_bar'),
                $image('image_media_id', 'Image')->required(fn (Get $get) => $get('kind') === 'popup')
                    ->visible(fn (Get $get) => $get('kind') === 'popup'),
                $image('mobile_image_media_id', 'Mobile image (optional)')->visible(fn (Get $get) => $get('kind') === 'popup'),
                TextInput::make('alt')->label('Alt text')->maxLength(150)->visible(fn (Get $get) => $get('kind') === 'popup'),
                TextInput::make('link')->maxLength(500)->placeholder('/offers/'),
                TextInput::make('button_label')->label('Button text')->maxLength(30),
                Select::make('pages')->options(Banners::PAGES)->default('all')->selectablePlaceholder(false),
                Select::make('frequency')->label('How often')->options(Banners::FREQUENCY)->default('once_per_day')->selectablePlaceholder(false),
                DateTimePicker::make('starts_at')->label('Show from')->timezone($tz)->seconds(false),
                DateTimePicker::make('ends_at')->label('Show until')->timezone($tz)->seconds(false),
            ])->columns(3)->defaultItems(0)->maxItems(Banners::MAX)->reorderable()->collapsible()->cloneable()
                ->itemLabel(fn (array $state): ?string => ($state['name'] ?? null).(($state['enabled'] ?? true) ? '' : ' (off)'))
                ->addActionLabel('Add banner'),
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
            $this->guard(fn () => $this->service()->saveBanners((array) ($data['banners'] ?? []), $this->actor()));
        } catch (Halt) {
            return;
        }
        $this->afterDraftChanged();
        Notification::make()->success()->title('Banners saved to draft')->body('Publish to make them live.')->send();
    }
}
