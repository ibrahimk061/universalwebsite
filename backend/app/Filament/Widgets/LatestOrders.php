<?php

namespace App\Filament\Widgets;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Filament\Resources\Orders\OrderResource;
use App\Support\Money\Money;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class LatestOrders extends TableWidget
{
    /** Render with the page: on shared hosting a lazy widget is one more slow request (each showed "Loading…" for seconds). */
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = -7;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Latest orders';

    public static function canView(): bool
    {
        return auth()->user()?->can(Permission::OrdersView->value) ?? false;
    }

    public function table(Table $table): Table
    {
        $tz = (string) config('store.display_timezone');

        return $table
            ->query(Order::query()->latest('placed_at')->limit(8))
            ->paginated(false)
            ->columns([
                TextColumn::make('reference')->weight('bold')
                    ->description(fn (Order $record) => $record->placed_at->setTimezone($tz)->format('d M, h:i A')),
                TextColumn::make('grand_total_amount')->label('Total')->formatStateUsing(fn (int $state) => Money::format($state)),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (OrderStatus $state) => $state->label())->color(fn (OrderStatus $state) => $state->color()),
            ])
            ->recordUrl(fn (Order $record) => OrderResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('No orders yet');
    }
}
