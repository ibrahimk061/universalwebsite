<?php

namespace App\Filament\Pages;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Integrations\Exceptions\IntegrationRuleViolation;
use App\Domain\Notifications\Services\OrderSmsNotifier;
use App\Domain\Notifications\Services\SmsTemplateService;
use App\Domain\Notifications\Sms\SmsText;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** Integrations → SMS messages: what the customer gets at each order step. */
class SmsMessagesPage extends Page
{
    protected static ?string $slug = 'integrations/sms-messages';

    protected static ?string $title = 'SMS messages';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftEllipsis;

    protected static string|UnitEnum|null $navigationGroup = 'Integrations';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_staff && $user->is_active
            && $user->can(Permission::SettingsManage->value);
    }

    public function mount(): void
    {
        $this->form->fill(app(SmsTemplateService::class)->values());
    }

    public function form(Schema $schema): Schema
    {
        $provider = OrderSmsNotifier::provider();
        $sections = [
            Text::make($provider !== null
                ? 'Messages are sent with '.$provider->label().'. Each order step sends its message once.'
                : 'No SMS provider is switched on, so nothing is sent. Add one in Integrations → SMS gateways and turn it on.'),
            Text::make('Placeholders: '.implode(' ', OrderSmsNotifier::PLACEHOLDERS).'. Bangla or the ৳ sign makes a unicode SMS (70 characters per part instead of 160).'),
        ];
        foreach (OrderSmsNotifier::EVENTS as $event => $label) {
            $sections[] = Section::make($label)->compact()->schema([
                Toggle::make("{$event}.is_enabled")->label('Send this message'),
                Textarea::make("{$event}.body")->hiddenLabel()->rows(3)->maxLength(SmsTemplateService::MAX_LENGTH)->live(debounce: 500)
                    ->helperText(fn (Get $get) => self::partsHint((string) $get("{$event}.body"))),
            ]);
        }

        return $schema->components($sections)->statePath('data');
    }

    private static function partsHint(string $body): string
    {
        if (trim($body) === '') {
            return 'Empty';
        }
        $parts = SmsText::parts($body);

        return mb_strlen($body).' characters before placeholders are filled · about '.$parts.' SMS part'.($parts === 1 ? '' : 's')
            .(SmsText::isUnicode($body) ? ' (unicode)' : '');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save')->submit('save')])]),
        ]);
    }

    public function save(): void
    {
        /** @var User $actor */
        $actor = auth()->user();
        try {
            app(SmsTemplateService::class)->save($this->form->getState(), $actor);
        } catch (IntegrationRuleViolation $e) {
            throw ValidationException::withMessages(['data.'.$e->field => $e->getMessage()]);
        }
        Notification::make()->success()->title('SMS messages saved')->send();
    }
}
