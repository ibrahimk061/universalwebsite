<?php

namespace App\Filament\Pages\Appearance;

use App\Domain\Appearance\Support\Widgets;
use App\Filament\Resources\Categories\Schemas\CategoryForm;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;

/** Appearance → Widgets: footer blocks (text, links, contact, social, payment icons). */
class WidgetsPage extends AppearancePage
{
    protected static ?string $slug = 'appearance/widgets';

    protected static ?string $title = 'Widgets';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?int $navigationSort = 6;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->afterDraftChanged();
    }

    protected function afterDraftChanged(): void
    {
        $this->form->fill($this->service()->draftData()['widgets']);
    }

    public function form(Schema $schema): Schema
    {
        $tabs = [];
        foreach (Widgets::AREAS as $area => $label) {
            $tabs[] = Tab::make($label)->schema([
                Builder::make($area)->hiddenLabel()->blocks($this->blocks())
                    ->maxItems(Widgets::MAX_PER_AREA)->reorderable()->collapsible()->cloneable()
                    ->addActionLabel('Add widget'),
            ]);
        }

        return $schema->components([Tabs::make('Areas')->tabs($tabs)])->statePath('data');
    }

    /**
     * @return list<Block>
     */
    private function blocks(): array
    {
        $title = fn () => TextInput::make('title')->maxLength(60);

        return [
            Block::make('text')->label(Widgets::TYPES['text'])->icon(Heroicon::OutlinedDocumentText)->schema([
                $title(),
                RichEditor::make('html')->label('Text')->toolbarButtons(CategoryForm::TOOLBAR)->fileAttachments(false),
            ]),
            Block::make('links')->label(Widgets::TYPES['links'])->icon(Heroicon::OutlinedLink)->schema([
                $title(),
                Repeater::make('links')->schema([
                    TextInput::make('label')->required()->maxLength(60),
                    TextInput::make('url')->label('Link')->required()->maxLength(500)->placeholder('/about-us/ or https://…'),
                ])->columns(2)->defaultItems(0)->maxItems(15)->reorderable()->addActionLabel('Add link'),
            ]),
            Block::make('contact')->label(Widgets::TYPES['contact'])->icon(Heroicon::OutlinedPhone)->schema([
                $title(),
                TextInput::make('phone')->tel()->maxLength(20),
                TextInput::make('email')->email()->maxLength(191),
                Textarea::make('address')->rows(2)->maxLength(300),
                TextInput::make('hours')->label('Opening hours')->maxLength(120)->placeholder('Sat–Thu, 10 AM–8 PM'),
            ])->columns(2),
            Block::make('social')->label(Widgets::TYPES['social'])->icon(Heroicon::OutlinedShare)->schema(array_merge(
                [$title()],
                array_map(fn (string $key, string $label) => TextInput::make($key)->label($label)->url()->maxLength(500)->placeholder('https://…'),
                    array_keys(Widgets::SOCIAL), Widgets::SOCIAL),
                [Select::make('look')->label('Icon style')->options(Widgets::SOCIAL_LOOKS)->default('outline')->selectablePlaceholder(false)],
            ))->columns(2),
            Block::make('payment_icons')->label(Widgets::TYPES['payment_icons'])->icon(Heroicon::OutlinedCreditCard)->schema([
                $title(),
                CheckboxList::make('icons')->options(Widgets::PAYMENT_ICONS)->columns(3)
                    ->helperText('Only tick methods and couriers the store really uses.'),
            ]),
            Block::make('app_links')->label(Widgets::TYPES['app_links'])->icon(Heroicon::OutlinedDevicePhoneMobile)->schema([
                $title()->placeholder('Download our app'),
                TextInput::make('text')->label('Short text')->maxLength(160),
                TextInput::make('google_play')->label(Widgets::APP_STORES['google_play'])->url()->maxLength(500)->placeholder('https://play.google.com/store/apps/details?id=…'),
                TextInput::make('app_store')->label(Widgets::APP_STORES['app_store'])->url()->maxLength(500)->placeholder('https://apps.apple.com/…'),
            ])->columns(2),
        ];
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
            $this->guard(fn () => $this->service()->saveWidgets($data, $this->actor()));
        } catch (Halt) {
            return; // the error is already shown as a notification
        }
        Notification::make()->success()->title('Widgets saved to draft')->body('Publish to make them live.')->send();
    }
}
