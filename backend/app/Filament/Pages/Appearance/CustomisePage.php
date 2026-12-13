<?php

namespace App\Filament\Pages\Appearance;

use App\Domain\Appearance\Support\CustomCss;
use App\Domain\Identity\Enums\Permission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;

/**
 * Appearance → Customise (Owner only): custom CSS and site verification
 * codes. No custom JavaScript (D-14). Tracking IDs live under Integrations.
 */
class CustomisePage extends AppearancePage
{
    protected static ?string $slug = 'appearance/customise';

    protected static ?string $title = 'Customise';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCodeBracket;

    protected static ?int $navigationSort = 4;

    protected static Permission $permission = Permission::AppearanceCode;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->afterDraftChanged();
    }

    protected function afterDraftChanged(): void
    {
        $this->form->fill($this->service()->draftData()['customise']);
    }

    public function form(Schema $schema): Schema
    {
        $code = fn (string $key, string $label) => TextInput::make('verification.'.$key)->label($label)->maxLength(120)
            ->placeholder('Only the content="…" value');

        return $schema->components([
            Section::make('Custom CSS')
                ->description('Small style tweaks only. No @import, scripts or external URLs other than https://. Changes go live when published.')
                ->schema([
                    Textarea::make('custom_css')->hiddenLabel()->rows(14)->maxLength(CustomCss::MAX_BYTES)
                        ->extraInputAttributes(['class' => 'font-mono', 'spellcheck' => 'false']),
                ]),
            Section::make('Site verification')
                ->description('For Google Search Console, Bing Webmaster Tools, Facebook domain verification and Pinterest. Tracking IDs are under Integrations → Marketing.')
                ->schema([
                    $code('google', 'Google'), $code('bing', 'Bing'), $code('facebook', 'Facebook'), $code('pinterest', 'Pinterest'),
                ])->columns(2),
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
            $this->guard(fn () => $this->service()->saveCustomise($data, $this->actor()), asFieldErrors: true);
        } catch (Halt) {
            return;
        }
        Notification::make()->success()->title('Saved to draft')->body('Publish to make it live.')->send();
    }
}
