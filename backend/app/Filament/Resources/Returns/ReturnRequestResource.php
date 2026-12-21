<?php

namespace App\Filament\Resources\Returns;

use App\Domain\Returns\Enums\ReturnStatus;
use App\Domain\Returns\Models\ReturnRequest;
use App\Domain\Returns\Models\ReturnRequestItem;
use App\Domain\Returns\Models\ReturnRequestPhoto;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Returns\Pages\ListReturnRequests;
use App\Filament\Resources\Returns\Pages\ViewReturnRequest;
use App\Support\Money\Money;
use BackedEnum;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Orders → Returns (D-9): review customer requests, approve / reject, record refunds. */
class ReturnRequestResource extends Resource
{
    protected static ?string $model = ReturnRequest::class;

    protected static ?string $slug = 'returns';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Orders';

    protected static ?string $navigationLabel = 'Returns';

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'reference';

    public static function getNavigationBadge(): ?string
    {
        $n = ReturnRequest::query()->where('status', ReturnStatus::Requested->value)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        $tz = (string) config('store.display_timezone');
        $money = fn (?int $state) => $state === null ? '—' : Money::format($state);

        return $schema->components([
            Section::make('Request')->columnSpanFull()->schema([
                Grid::make(4)->schema([
                    TextEntry::make('status')->formatStateUsing(fn (ReturnStatus $state) => $state->label())->badge(),
                    TextEntry::make('order.reference')->label('Order')
                        ->url(fn (ReturnRequest $r) => OrderResource::getUrl('view', ['record' => $r->order])),
                    TextEntry::make('reason')->formatStateUsing(fn ($state) => $state->label()),
                    TextEntry::make('created_at')->label('Requested')->dateTime('d M Y, g:i A', $tz),
                ]),
                TextEntry::make('details')->placeholder('No details')->columnSpanFull(),
                RepeatableEntry::make('items')->columnSpanFull()->table([
                    TableColumn::make('Item'),
                    TableColumn::make('Qty'),
                    TableColumn::make('Paid'),
                ])->schema([
                    TextEntry::make('orderItem.product_name')->formatStateUsing(fn ($state, ReturnRequestItem $record) => $state.($record->orderItem->variant_label ? ' ('.$record->orderItem->variant_label.')' : '')),
                    TextEntry::make('quantity'),
                    TextEntry::make('amount')->formatStateUsing($money),
                ]),
                Text::make(fn (ReturnRequest $record) => new HtmlString(
                    '<div style="display:flex;gap:.75rem;flex-wrap:wrap">'.$record->photos->map(fn (ReturnRequestPhoto $p) => sprintf(
                        '<a href="%1$s" target="_blank" rel="noopener"><img src="%1$s" alt="Customer photo" style="height:9rem;width:9rem;object-fit:cover;border-radius:.5rem"></a>',
                        e(route('filament.admin.returns.photo', ['photo' => $p->id])),
                    ))->implode('').'</div>',
                )),
            ]),
            Section::make('Refund')->columnSpanFull()->schema([
                Grid::make(4)->schema([
                    TextEntry::make('items_amount')->label('Items paid')->formatStateUsing($money),
                    TextEntry::make('delivery_refundable')->label('Delivery charge refundable')
                        ->formatStateUsing(fn (bool $state) => $state ? 'Yes (wrong or damaged item)' : 'No'),
                    TextEntry::make('refund_amount')->label('Refunded')->formatStateUsing($money),
                    TextEntry::make('refund_method')->label('Paid by')->formatStateUsing(fn (?string $state) => $state ? ReturnRequest::REFUND_METHODS[$state] ?? $state : '—'),
                ]),
                TextEntry::make('refund_reference')->label('Reference')->placeholder('—'),
                TextEntry::make('rejection_reason')->label('Why it was rejected (shown to the customer)')->placeholder('—'),
                TextEntry::make('staff_note')->label('Staff note')->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $tz = (string) config('store.display_timezone');

        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('order'))
            ->columns([
                TextColumn::make('reference')->searchable()->weight('bold'),
                TextColumn::make('order.customer_name')->label('Customer'),
                TextColumn::make('reason')->formatStateUsing(fn ($state) => $state->label()),
                TextColumn::make('items_amount')->label('Items paid')->formatStateUsing(fn (int $state) => Money::format($state)),
                TextColumn::make('status')->badge()->formatStateUsing(fn (ReturnStatus $state) => $state->label())
                    ->color(fn (ReturnStatus $state) => match ($state) {
                        ReturnStatus::Requested => 'warning',
                        ReturnStatus::Approved => 'info',
                        ReturnStatus::Rejected => 'gray',
                        ReturnStatus::Refunded => 'success',
                    }),
                TextColumn::make('created_at')->label('Requested')->dateTime('d M Y, g:i A', $tz)->sortable(),
            ])
            ->filters([SelectFilter::make('status')->options(ReturnStatus::options())]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReturnRequests::route('/'),
            'view' => ViewReturnRequest::route('/{record}'),
        ];
    }
}
