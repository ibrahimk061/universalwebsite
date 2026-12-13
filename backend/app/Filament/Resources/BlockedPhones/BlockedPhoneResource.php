<?php

namespace App\Filament\Resources\BlockedPhones;

use App\Domain\Orders\Models\BlockedPhone;
use App\Domain\Orders\Services\BlockedPhoneService;
use App\Filament\Resources\BlockedPhones\Pages\ManageBlockedPhones;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Phone block list (D-4): numbers that may not place orders, e.g. after
 * repeated fake COD orders. Order & Support, Manager and Owner.
 */
class BlockedPhoneResource extends Resource
{
    protected static ?string $model = BlockedPhone::class;

    protected static ?string $slug = 'orders/blocked-phones';

    protected static ?string $modelLabel = 'blocked phone';

    protected static ?string $navigationLabel = 'Blocked phones';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNoSymbol;

    protected static string|UnitEnum|null $navigationGroup = 'Orders';

    protected static ?int $navigationSort = 9;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('phone')->label('Mobile number')->required()->maxLength(20)->placeholder('01XXXXXXXXX'),
            TextInput::make('reason')->maxLength(255)->placeholder('e.g. Refused 3 COD deliveries'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('blocker:id,name'))
            ->columns([
                TextColumn::make('phone')->searchable(),
                TextColumn::make('reason')->wrap()->placeholder('—'),
                TextColumn::make('blocker.name')->label('Blocked by')->placeholder('—'),
                TextColumn::make('created_at')->label('Blocked on')->dateTime(timezone: (string) config('store.display_timezone'))->sortable(),
            ])
            ->recordActions([
                Action::make('unblock')->label('Unblock')->color('danger')->icon(Heroicon::OutlinedTrash)
                    ->requiresConfirmation()
                    ->modalDescription('This number will be able to place orders again.')
                    ->visible(fn (BlockedPhone $record) => auth()->user()?->can('delete', $record) ?? false)
                    ->action(function (BlockedPhone $record) {
                        app(BlockedPhoneService::class)->unblock($record, self::actor());
                        Notification::make()->success()->title('Number unblocked')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBlockedPhones::route('/')];
    }

    public static function actor(): User
    {
        /** @var User $actor */
        $actor = auth()->user();

        return $actor;
    }
}
