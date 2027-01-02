<?php

namespace App\Filament\Resources\Integrations;

use App\Domain\Integrations\Enums\IntegrationCategory;
use App\Domain\Integrations\Exceptions\IntegrationRuleViolation;
use App\Domain\Integrations\Models\Integration;
use App\Domain\Integrations\Services\IntegrationCatalog;
use App\Domain\Integrations\Services\IntegrationField;
use App\Domain\Integrations\Services\IntegrationProvider;
use App\Domain\Integrations\Services\IntegrationService;
use App\Domain\Notifications\Email\EmailException;
use App\Domain\Notifications\Email\EmailMessage;
use App\Domain\Notifications\Services\OrderEmailNotifier;
use App\Domain\Notifications\Services\OrderSmsNotifier;
use App\Domain\Notifications\Sms\SmsException;
use App\Domain\Payments\Exceptions\PaymentException;
use App\Domain\Payments\Services\PaymentService;
use App\Domain\Shipping\Couriers\CourierBookingService;
use App\Domain\Shipping\Couriers\CourierException;
use App\Models\User;
use App\Support\Phone\BangladeshPhone;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Base for the "Integrations" menu: one resource per category, like the
 * owner's FlowTech admin. Secrets are typed in, saved encrypted and never
 * shown again; leaving a secret empty keeps the saved value.
 */
abstract class IntegrationResource extends Resource
{
    protected static ?string $model = Integration::class;

    protected static string|UnitEnum|null $navigationGroup = 'Integrations';

    abstract public static function category(): IntegrationCategory;

    public static function getNavigationLabel(): string
    {
        return static::category()->label();
    }

    public static function getPluralModelLabel(): string
    {
        return static::category()->label();
    }

    public static function getModelLabel(): string
    {
        return 'provider';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('category', static::category()->value);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('provider')
            ->emptyStateHeading('No providers added yet')
            ->emptyStateDescription('Use "Add provider" to connect one.')
            ->columns([
                TextColumn::make('provider')->label('Provider')
                    ->formatStateUsing(fn (Integration $record) => $record->label())
                    ->description(fn (Integration $record) => $record->definition()?->description),
                TextColumn::make('mode')->label('Connection')->badge()
                    ->state(fn (Integration $record) => ($record->definition()?->hasApi ?? false) ? 'API' : 'Manual'),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('updated_at')->label('Updated')->since(),
            ])
            ->recordActions([
                static::configureAction(),
                Action::make('testConnection')->label('Test connection')->icon(Heroicon::OutlinedSignal)->color('gray')
                    ->visible(fn (Integration $record) => array_key_exists($record->provider, CourierBookingService::BOOKABLE) || array_key_exists($record->provider, PaymentService::GATEWAYS))
                    ->action(function (Integration $record) {
                        try {
                            if (! $record->is_active) {
                                throw new CourierException('Turn the provider on (Active) first.');
                            }
                            $message = array_key_exists($record->provider, PaymentService::GATEWAYS)
                                ? app(PaymentService::class)->gateway($record->provider)->ping()
                                : app(CourierBookingService::class)->gateway($record->provider)->ping();
                            IntegrationService::log($record, 'test_connection', true, $message);
                            Notification::make()->success()->title($message)->send();
                        } catch (CourierException|PaymentException $e) {
                            IntegrationService::log($record, 'test_connection', false, $e->getMessage());
                            Notification::make()->danger()->title('Connection failed')->body($e->getMessage())->send();
                        }
                    }),
                Action::make('testSms')->label('Send test SMS')->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)->color('gray')
                    ->visible(fn (Integration $record) => array_key_exists($record->provider, OrderSmsNotifier::GATEWAYS))
                    ->schema([TextInput::make('phone')->label('Send to (Bangladeshi mobile)')->required()->tel()->maxLength(20)])
                    ->action(function (Integration $record, array $data) {
                        $phone = BangladeshPhone::normalize((string) $data['phone']);
                        if ($phone === null) {
                            Notification::make()->danger()->title('Enter a valid Bangladeshi mobile number.')->send();

                            throw new Halt;
                        }
                        try {
                            (new (OrderSmsNotifier::GATEWAYS[$record->provider])($record))->send($phone, 'Test message from '.config('store.name').'.');
                            IntegrationService::log($record, 'test_sms', true, 'Test SMS sent');
                            Notification::make()->success()->title('Test SMS sent')->send();
                        } catch (SmsException $e) {
                            IntegrationService::log($record, 'test_sms', false, $e->getMessage());
                            Notification::make()->danger()->title('SMS failed')->body($e->getMessage())->send();
                        }
                    }),
                Action::make('testEmail')->label('Send test email')->icon(Heroicon::OutlinedEnvelope)->color('gray')
                    ->visible(fn (Integration $record) => array_key_exists($record->provider, OrderEmailNotifier::GATEWAYS))
                    ->schema([TextInput::make('email')->label('Send to')->required()->email()->maxLength(191)])
                    ->action(function (Integration $record, array $data) {
                        $to = trim((string) $data['email']);
                        $store = (string) config('store.name');
                        try {
                            OrderEmailNotifier::gateway($record)->send(new EmailMessage(
                                [$to],
                                'Test email from '.$store,
                                '<p>This is a test email from '.e($store).'. Order emails will be sent with these settings.</p>',
                                'This is a test email from '.$store.'. Order emails will be sent with these settings.',
                            ));
                            IntegrationService::log($record, 'test_email', true, 'Test email sent to '.OrderEmailNotifier::mask($to));
                            Notification::make()->success()->title('Test email sent')->send();
                        } catch (EmailException $e) {
                            IntegrationService::log($record, 'test_email', false, $e->getMessage());
                            Notification::make()->danger()->title('Email failed')->body($e->getMessage())->send();
                        }
                    }),
                Action::make('remove')->label('Remove')->color('danger')->icon(Heroicon::OutlinedTrash)
                    ->requiresConfirmation()
                    ->modalDescription('Deletes the saved keys for this provider. Sync logs are kept.')
                    ->action(function (Integration $record) {
                        app(IntegrationService::class)->remove($record, static::actor());
                        Notification::make()->success()->title('Provider removed')->send();
                    }),
            ]);
    }

    public static function addAction(): Action
    {
        return Action::make('addProvider')->label('Add provider')->icon(Heroicon::OutlinedPlus)
            ->modalSubmitActionLabel('Save')
            ->schema(fn () => [
                Select::make('provider')->required()->live()
                    ->options(fn () => collect(IntegrationCatalog::forCategory(static::category()))
                        ->reject(fn (IntegrationProvider $p) => Integration::query()->where('provider', $p->key)->exists())
                        ->map(fn (IntegrationProvider $p) => $p->label)->all()),
                ...static::providerFields(fn (Get $get) => IntegrationCatalog::find((string) $get('provider'))),
            ])
            ->action(fn (array $data) => static::save((string) ($data['provider'] ?? ''), $data));
    }

    public static function configureAction(): Action
    {
        return Action::make('configure')->label('Configure')->icon(Heroicon::OutlinedCog6Tooth)
            ->modalHeading(fn (Integration $record) => 'Configure '.$record->label())
            ->fillForm(fn (Integration $record) => [
                'display_name' => $record->display_name,
                'is_active' => $record->is_active,
                'fields' => [$record->provider => $record->settings ?? []],
            ])
            ->schema(fn (Integration $record) => static::providerFields(fn () => $record->definition(), $record))
            ->action(fn (Integration $record, array $data) => static::save($record->provider, $data));
    }

    /**
     * @param  callable(Get): ?IntegrationProvider  $provider
     * @return list<Component>
     */
    protected static function providerFields(callable $provider, ?Integration $record = null): array
    {
        $fields = [
            TextInput::make('display_name')->label('Display name')->maxLength(120)
                ->placeholder(fn (Get $get) => $provider($get)?->label),
            Toggle::make('is_active')->label('Active'),
            Placeholder::make('manual')->hiddenLabel()
                ->content('This provider has no API connection. Staff record tracking numbers on orders by hand.')
                ->visible(fn (Get $get) => $provider($get) !== null && ! $provider($get)->hasApi),
            Placeholder::make('webhook_url')->label('Webhook URL')
                ->content(fn (Get $get) => route('api.v1.webhooks.couriers.'.$provider($get)?->key))
                ->helperText(fn (Get $get) => match ($provider($get)?->key) {
                    'pathao' => 'Paste this in the Pathao merchant panel (Developers API → Webhook) with the same webhook secret you save below.',
                    'carrybee' => 'Paste this in the Carrybee merchant panel (Webhook) with the same webhook signature you save below.',
                    default => 'Paste this in the Steadfast portal (Settings → Webhook) with the same bearer token you save below.',
                })
                ->visible(fn (Get $get) => array_key_exists((string) $provider($get)?->key, CourierBookingService::BOOKABLE)),
        ];

        foreach (IntegrationCatalog::all() as $definition) {
            foreach ($definition->fields as $field) {
                $fields[] = static::input($definition, $field, $record)
                    ->visible(fn (Get $get) => $provider($get)?->key === $definition->key);
            }
        }

        return $fields;
    }

    protected static function input(IntegrationProvider $provider, IntegrationField $field, ?Integration $record): Component
    {
        $path = 'fields.'.$provider->key.'.'.$field->key;
        if ($field->options !== null) {
            return Select::make($path)->label($field->label)
                ->options(array_combine($field->options, $field->options));
        }

        $input = TextInput::make($path)->label($field->label)->maxLength(4000)->helperText($field->help);
        if ($field->secret) {
            $saved = $record?->credential($field->key) !== null;
            $input->password()->revealable(false)->autocomplete('new-password')
                ->placeholder($saved ? 'Saved. Leave empty to keep it.' : null);
        }

        return $input;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected static function save(string $provider, array $data): void
    {
        try {
            app(IntegrationService::class)->save($provider, [
                'display_name' => $data['display_name'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? false),
                'values' => (array) ($data['fields'][$provider] ?? []),
            ], static::actor());
        } catch (IntegrationRuleViolation $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            throw new Halt;
        }
        Notification::make()->success()->title('Saved')->send();
    }

    protected static function actor(): User
    {
        /** @var User $actor */
        $actor = auth()->user();

        return $actor;
    }
}
