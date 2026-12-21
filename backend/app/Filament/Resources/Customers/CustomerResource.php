<?php

namespace App\Filament\Resources\Customers;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\User;
use App\Support\Money\Money;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Customer accounts (FlowTech "Parties → Customers"), read-only: name,
 * contact, order count and value. Guests are found through Orders by phone.
 */
class CustomerResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'customers';

    protected static ?string $modelLabel = 'customer';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUser;

    protected static ?string $recordTitleAttribute = 'name';

    /** Order value counts every order except cancelled/failed, like the dashboard. */
    private const EXCLUDED = [OrderStatus::Cancelled, OrderStatus::Failed];

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_staff && $user->is_active && $user->can(Permission::CustomersView->value);
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny() && $record instanceof User && ! $record->is_staff;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $excluded = array_map(fn (OrderStatus $s) => $s->value, self::EXCLUDED);

        return parent::getEloquentQuery()->where('is_staff', false)
            ->withCount('orders')
            ->withSum(['orders as order_value' => fn (Builder $q) => $q->whereNotIn('status', $excluded)], 'grand_total_amount')
            ->withMax('orders as last_order_at', 'placed_at');
    }

    public static function table(Table $table): Table
    {
        $tz = (string) config('store.display_timezone');

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->weight('bold')
                    ->description(fn (User $record) => $record->email),
                TextColumn::make('phone')->searchable()->copyable(),
                TextColumn::make('orders_count')->label('Orders')->sortable()->alignEnd(),
                TextColumn::make('order_value')->label('Order value')->sortable()->alignEnd()
                    ->formatStateUsing(fn ($state) => Money::format((int) $state))->placeholder(Money::format(0)),
                TextColumn::make('last_order_at')->label('Last order')->sortable()
                    ->formatStateUsing(fn ($state) => $state ? Carbon::parse($state, 'UTC')->setTimezone($tz)->format('d M Y') : null)
                    ->placeholder('Never'),
                TextColumn::make('created_at')->label('Joined')->date('d M Y', $tz)->sortable(),
                TextColumn::make('is_active')->label('Account')->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? 'Active' : 'Disabled')
                    ->color(fn (bool $state) => $state ? 'success' : 'gray'),
            ])
            ->filters([
                Filter::make('has_orders')->label('Has ordered')->query(fn (Builder $query) => $query->has('orders')),
                Filter::make('no_orders')->label('Never ordered')->query(fn (Builder $query) => $query->doesntHave('orders')),
            ])
            ->recordActions([ViewAction::make()])
            ->paginated([25, 50, 100]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $tz = (string) config('store.display_timezone');

        return $schema->components([
            Section::make('Customer')->columns(3)->schema([
                TextEntry::make('name'),
                TextEntry::make('phone')->copyable()->placeholder('—'),
                TextEntry::make('email')->copyable()->placeholder('—'),
                TextEntry::make('orders_count')->label('Orders'),
                TextEntry::make('order_value')->label('Order value (excl. cancelled)')
                    ->formatStateUsing(fn ($state) => Money::format((int) $state))->placeholder(Money::format(0)),
                TextEntry::make('created_at')->label('Joined')->dateTime('d M Y, h:i A', $tz),
            ]),
            Section::make('Orders')->schema([
                RepeatableEntry::make('orders')->hiddenLabel()
                    ->state(fn (User $record) => $record->orders()->latest('placed_at')->limit(50)->get())
                    ->table([
                        TableColumn::make('Order'),
                        TableColumn::make('Placed'),
                        TableColumn::make('Total'),
                        TableColumn::make('Status'),
                    ])
                    ->schema([
                        TextEntry::make('reference')->weight('bold')
                            ->url(fn (Order $record) => OrderResource::getUrl('view', ['record' => $record])),
                        TextEntry::make('placed_at')->dateTime('d M Y, h:i A', $tz),
                        TextEntry::make('grand_total_amount')->formatStateUsing(fn (int $state) => Money::format($state)),
                        TextEntry::make('status')->badge()
                            ->formatStateUsing(fn (OrderStatus $state) => $state->label())->color(fn (OrderStatus $state) => $state->color()),
                    ])
                    ->placeholder('No orders yet'),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'view' => ViewCustomer::route('/{record}'),
        ];
    }
}
