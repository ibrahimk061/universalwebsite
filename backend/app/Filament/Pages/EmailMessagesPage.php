<?php

namespace App\Filament\Pages;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Integrations\Exceptions\IntegrationRuleViolation;
use App\Domain\Notifications\Services\EmailTemplateService;
use App\Domain\Notifications\Services\OrderEmailNotifier;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** Integrations → Email messages: the order emails to the customer and the new-order alert to staff. */
class EmailMessagesPage extends Page
{
    protected static ?string $slug = 'integrations/email-messages';

    protected static ?string $title = 'Email messages';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelopeOpen;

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
        $this->form->fill(app(EmailTemplateService::class)->values());
    }

    public function form(Schema $schema): Schema
    {
        $provider = OrderEmailNotifier::provider();
        $sections = [
            Text::make($provider !== null
                ? 'Emails are sent with '.$provider->label().'. Each order step sends its email once. Customers get emails only when they gave an email address.'
                : 'No email provider (SMTP, Resend or SendGrid) is switched on, so nothing is sent. Add one in Integrations → Email and turn it on.'),
            Text::make('Placeholders: '.implode(' ', OrderEmailNotifier::PLACEHOLDERS).'. The order items, totals and delivery address are added below your text automatically. Leave an empty line between paragraphs.'),
        ];
        foreach (OrderEmailNotifier::events() as $event => $label) {
            $sections[] = Section::make($label)->compact()
                ->description($event === OrderEmailNotifier::STAFF_EVENT ? 'Sent to the "New order alert to" addresses saved on the email provider.' : null)
                ->schema([
                    Toggle::make("{$event}.is_enabled")->label('Send this email'),
                    TextInput::make("{$event}.subject")->label('Subject')->maxLength(EmailTemplateService::SUBJECT_MAX),
                    Textarea::make("{$event}.body")->label('Text')->rows(5)->maxLength(EmailTemplateService::BODY_MAX),
                ]);
        }

        return $schema->components($sections)->statePath('data');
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
            app(EmailTemplateService::class)->save($this->form->getState(), $actor);
        } catch (IntegrationRuleViolation $e) {
            throw ValidationException::withMessages(['data.'.$e->field => $e->getMessage()]);
        }
        Notification::make()->success()->title('Email messages saved')->send();
    }
}
