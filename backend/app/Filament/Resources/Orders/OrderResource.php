<?php

namespace App\Filament\Resources\Orders;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Orders\Enums\FulfilmentStatus;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Exceptions\OrderRuleViolation;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\Orders\Services\OrderWorkflow;
use App\Domain\Payments\Models\Payment;
use App\Domain\Shipping\Couriers\CourierBookingService;
use App\Domain\Shipping\Couriers\CourierException;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Http\Controllers\Admin\CourierLabelController;
use App\Models\User;
use App\Support\Money\Money;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Orders (P1-7). Staff never create or edit order lines here: orders come
 * from checkout and change only through OrderWorkflow actions.
 */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $slug = 'orders';

    protected static ?string $recordTitleAttribute = 'reference';

    protected static ?string $recordRouteKeyName = 'reference';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|UnitEnum|null $navigationGroup = 'Orders';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        $pending = Order::query()->where('status', OrderStatus::Pending)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Pending orders waiting for a confirmation call';
    }

    public static function infolist(Schema $schema): Schema
    {
        $tz = (string) config('store.display_timezone');
        $money = fn (?int $state) => Money::format((int) $state);

        return $schema->components([
            Grid::make(3)->columnSpanFull()->schema([
                Section::make('Order')->columnSpan(1)->schema([
                    TextEntry::make('status')->badge()
                        ->formatStateUsing(fn (OrderStatus $state) => $state->label())->color(fn (OrderStatus $state) => $state->color()),
                    TextEntry::make('payment_status')->label('Payment')->badge()
                        ->formatStateUsing(fn (PaymentStatus $state, Order $record) => $state->label().' ('.self::paymentMethodLabel($record).')')->color(fn (PaymentStatus $state) => $state->color()),
                    TextEntry::make('fulfilment_status')->label('Fulfilment')->badge()
                        ->formatStateUsing(fn (FulfilmentStatus $state) => $state->label())->color(fn (FulfilmentStatus $state) => $state->color()),
                    TextEntry::make('placed_at')->label('Placed')->dateTime('d M Y, h:i A', $tz),
                    TextEntry::make('cancel_reason')->label('Cancel reason')->visible(fn (Order $record) => $record->cancel_reason !== null),
                ]),
                Section::make('Customer')->columnSpan(1)->schema([
                    TextEntry::make('customer_name')->label('Name'),
                    TextEntry::make('customer_phone')->label('Phone')->copyable()
                        ->url(fn (Order $record) => 'tel:'.$record->customer_phone),
                    TextEntry::make('customer_email')->label('Email')->placeholder('—'),
                    TextEntry::make('user_id')->label('Account')->formatStateUsing(fn ($state) => $state ? 'Registered customer' : 'Guest')->placeholder('Guest'),
                ]),
                Section::make('Delivery')->columnSpan(1)->schema([
                    TextEntry::make('address.address_line')->label('Address'),
                    TextEntry::make('address.landmark')->label('Landmark')->placeholder('—'),
                    TextEntry::make('address.police_station')->label('Police station'),
                    TextEntry::make('address.district')->label('District'),
                    TextEntry::make('shipping_method_title')->label('Delivery option')
                        ->suffix(fn (Order $record) => $record->shipping_zone_name ? ' ('.$record->shipping_zone_name.')' : ''),
                    TextEntry::make('latestShipment.tracking_number')->label('Courier / tracking')->placeholder('Not shipped yet')
                        ->formatStateUsing(fn (Order $record) => $record->latestShipment?->courierLabel().' · '.$record->latestShipment?->tracking_number),
                    TextEntry::make('latestShipment.courier_status')->label('Courier status')->badge()
                        ->visible(fn (Order $record) => $record->latestShipment?->consignment_id !== null)
                        ->placeholder('Waiting for courier')
                        ->formatStateUsing(fn (?string $state) => $state ? ucfirst(str_replace('_', ' ', $state)) : null)
                        ->helperText(fn (Order $record) => 'Consignment '.$record->latestShipment?->consignment_id
                            .($record->latestShipment?->courier_status_at ? ' · updated '.$record->latestShipment->courier_status_at->diffForHumans() : '')),
                ]),
            ]),
            Section::make('Items')->columnSpanFull()->schema([
                RepeatableEntry::make('items')->hiddenLabel()->table([
                    TableColumn::make('Product'),
                    TableColumn::make('SKU'),
                    TableColumn::make('Unit price'),
                    TableColumn::make('Qty'),
                    TableColumn::make('VAT'),
                    TableColumn::make('Line total'),
                ])->schema([
                    TextEntry::make('product_name')
                        ->formatStateUsing(fn (OrderItem $record) => $record->product_name.($record->variant_label ? ' ('.$record->variant_label.')' : '')),
                    TextEntry::make('sku'),
                    TextEntry::make('unit_price_amount')->formatStateUsing($money),
                    TextEntry::make('quantity'),
                    TextEntry::make('vat_amount')->formatStateUsing(fn (OrderItem $record) => Money::format($record->vat_amount).' ('.($record->vat_rate_bp / 100).'%)'),
                    TextEntry::make('line_total_amount')->formatStateUsing($money),
                ]),
                Grid::make(5)->schema([
                    TextEntry::make('subtotal_amount')->label('Subtotal')->formatStateUsing($money),
                    TextEntry::make('vat_amount')->label('VAT')->formatStateUsing($money),
                    TextEntry::make('discount_amount')->label('Discount')->formatStateUsing($money)
                        ->helperText(fn (Order $record) => $record->coupon_code ? 'Coupon '.$record->coupon_code : null),
                    TextEntry::make('shipping_amount')->label('Delivery')->formatStateUsing($money),
                    TextEntry::make('grand_total_amount')->label('Total')->formatStateUsing($money)->weight('bold')
                        ->helperText(fn (Order $record) => $record->paid_amount > 0
                            ? 'Paid '.Money::format($record->paid_amount).' · to collect '.Money::format($record->amountDue())
                            : 'To collect '.Money::format($record->amountDue())),
                ]),
            ]),
            Section::make('Payments')->columnSpanFull()->collapsible()
                ->visible(fn (Order $record) => $record->payments()->exists())
                ->description('Online payments are recorded only after bKash/Nagad confirm them through their API.')
                ->schema([
                    RepeatableEntry::make('payments')->hiddenLabel()->table([
                        TableColumn::make('When'),
                        TableColumn::make('Method'),
                        TableColumn::make('For'),
                        TableColumn::make('Amount'),
                        TableColumn::make('Status'),
                        TableColumn::make('Transaction ID'),
                    ])->schema([
                        TextEntry::make('created_at')->dateTime('d M, h:i A', $tz),
                        TextEntry::make('gateway')->formatStateUsing(fn (Payment $record) => $record->gatewayLabel()
                            .($record->payer_account ? ' · '.$record->payer_account : '')),
                        TextEntry::make('purpose')->formatStateUsing(fn (string $state) => Payment::PURPOSE_LABELS[$state] ?? $state),
                        TextEntry::make('amount')->formatStateUsing($money),
                        TextEntry::make('status')->badge()->formatStateUsing(fn (string $state) => ucfirst($state))
                            ->color(fn (string $state) => match ($state) {
                                'paid' => 'success', 'failed' => 'danger', 'cancelled' => 'gray', default => 'warning'
                            })
                            ->helperText(fn (Payment $record) => $record->failure_reason),
                        TextEntry::make('gateway_trx_id')->placeholder('—')->copyable(),
                    ]),
                ]),
            Grid::make(2)->columnSpanFull()->schema([
                Section::make('Notes')->schema([
                    TextEntry::make('customer_note')->label('From the customer')->placeholder('—'),
                    TextEntry::make('staff_note')->label('Staff note (internal)')->placeholder('—'),
                ]),
                Section::make('History')->schema([
                    RepeatableEntry::make('statusHistory')->hiddenLabel()->table([
                        TableColumn::make('When'),
                        TableColumn::make('Change'),
                        TableColumn::make('By'),
                        TableColumn::make('Note'),
                    ])->schema([
                        TextEntry::make('created_at')->dateTime('d M, h:i A', $tz),
                        TextEntry::make('to')->formatStateUsing(fn (OrderStatusHistory $record) => str_replace('_', ' ', $record->field).': '
                            .($record->from !== null ? str_replace('_', ' ', $record->from).' → ' : '').str_replace('_', ' ', $record->to)),
                        TextEntry::make('actor.name')->placeholder('Customer / system'),
                        TextEntry::make('note')->placeholder('—'),
                    ]),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $tz = (string) config('store.display_timezone');

        return $table
            ->defaultSort('placed_at', 'desc')
            ->columns([
                TextColumn::make('reference')->searchable()->copyable()->weight('bold'),
                TextColumn::make('placed_at')->label('Placed')->dateTime('d M Y, h:i A', $tz)->sortable(),
                TextColumn::make('customer_name')->label('Customer')->searchable()
                    ->description(fn (Order $record) => $record->customer_phone),
                TextColumn::make('customer_phone')->label('Phone')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('grand_total_amount')->label('Total')->formatStateUsing(fn (int $state) => Money::format($state))->sortable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (OrderStatus $state) => $state->label())->color(fn (OrderStatus $state) => $state->color()),
                TextColumn::make('payment_status')->label('Payment')->badge()
                    ->formatStateUsing(fn (PaymentStatus $state) => $state->label())->color(fn (PaymentStatus $state) => $state->color()),
                TextColumn::make('fulfilment_status')->label('Fulfilment')->badge()->toggleable()
                    ->formatStateUsing(fn (FulfilmentStatus $state) => $state->label())->color(fn (FulfilmentStatus $state) => $state->color()),
            ])
            ->filters([
                SelectFilter::make('status')->options(OrderStatus::options())->multiple(),
                SelectFilter::make('payment_status')->label('Payment')->options(PaymentStatus::options()),
                Filter::make('placed')->label('Placed between')
                    ->schema([
                        DatePicker::make('from')->label('Placed from'),
                        DatePicker::make('until')->label('Placed until'),
                    ])
                    ->query(function (Builder $query, array $data) {
                        $tz = (string) config('store.display_timezone');
                        if (filled($data['from'] ?? null)) {
                            $query->where('placed_at', '>=', Carbon::parse($data['from'], $tz)->startOfDay()->utc());
                        }
                        if (filled($data['until'] ?? null)) {
                            $query->where('placed_at', '<=', Carbon::parse($data['until'], $tz)->endOfDay()->utc());
                        }
                    })
                    ->indicateUsing(fn (array $data) => array_values(array_filter([
                        filled($data['from'] ?? null) ? 'From '.$data['from'] : null,
                        filled($data['until'] ?? null) ? 'Until '.$data['until'] : null,
                    ]))),
                Filter::make('open')->label('Open orders only')
                    ->query(fn (Builder $query) => $query->whereIn('status', Order::OPEN_STATUSES)),
            ])
            ->recordActions([ViewAction::make()])
            ->toolbarActions([
                BulkActionGroup::make([
                    self::bulkStatus('bulk_process', OrderStatus::Processing, 'Start processing'),
                    self::bulkStatus('bulk_pack', OrderStatus::Packed, 'Mark packed'),
                    BulkAction::make('bulk_book')->label('Book courier')->icon(Heroicon::OutlinedPaperAirplane)
                        ->visible(fn () => CourierBookingService::available() !== [])
                        ->modalDescription('Only packed orders are booked; each order is sent on its own and failures are listed. COD amount = order total for unpaid orders. Up to '.CourierBookingService::MAX_BULK.' at a time.')
                        ->schema([
                            Select::make('courier')->options(fn () => CourierBookingService::available())
                                ->default(fn () => array_key_first(CourierBookingService::available()))->required(),
                        ])
                        ->action(fn (Collection $records, array $data) => self::bulkBook($records, (string) $data['courier'])),
                    BulkAction::make('bulk_labels')->label('Print courier labels')->icon(Heroicon::OutlinedTag)
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records) {
                            if ($records->count() > CourierLabelController::MAX) {
                                Notification::make()->danger()->title('Print at most '.CourierLabelController::MAX.' labels at a time.')->send();

                                return null;
                            }

                            return redirect()->route('filament.admin.orders.labels', ['orders' => $records->pluck('reference')->implode(',')]);
                        }),
                    self::bulkStatus('bulk_deliver', OrderStatus::Delivered, 'Mark delivered'),
                    BulkAction::make('bulk_cancel')->label('Cancel selected')->color('danger')->icon(Heroicon::OutlinedXCircle)
                        ->requiresConfirmation()
                        ->modalDescription('Each order is checked on its own; orders that cannot be cancelled are skipped and listed.')
                        ->schema([Textarea::make('reason')->label('Reason')->required()->maxLength(255)])
                        ->action(fn (Collection $records, array $data) => self::runBulk(
                            $records, 'cancelled',
                            fn (OrderWorkflow $w, Order $o) => $w->cancel($o, self::actor(), (string) $data['reason']))),
                ])->visible(fn () => self::actor()->can(Permission::OrdersManage->value)),
            ]);
    }

    /** @param  Collection<int, Order>  $records */
    private static function bulkBook(Collection $records, string $courier): void
    {
        try {
            $result = app(CourierBookingService::class)->book($records, $courier, self::actor());
        } catch (CourierException|AuthorizationException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return;
        }
        $ok = count($result['booked']);
        $failed = array_map(fn ($ref, $msg) => $ref.': '.$msg, array_keys($result['failed']), $result['failed']);
        $note = Notification::make()->title($ok.' '.($ok === 1 ? 'order' : 'orders').' booked');
        if ($failed === []) {
            $note->success();
        } else {
            $note->warning()->body(count($failed).' not booked:<br>'.implode('<br>', array_map('e', array_slice($failed, 0, 10)))
                .(count($failed) > 10 ? '<br>…' : ''))->persistent();
        }
        $note->send();
    }

    private static function bulkStatus(string $name, OrderStatus $to, string $label): BulkAction
    {
        return BulkAction::make($name)->label($label)->icon(Heroicon::OutlinedArrowRightCircle)
            ->requiresConfirmation()
            ->modalDescription('Orders that cannot move to "'.$to->label().'" from their current status are skipped and listed.')
            ->action(fn (Collection $records) => self::runBulk(
                $records, strtolower($to->label()),
                fn (OrderWorkflow $w, Order $o) => $w->transition($o, $to, self::actor())));
    }

    /**
     * Applies one workflow step to every selected order. Each order goes
     * through OrderWorkflow (state machine + permissions) on its own, so a
     * bad record never blocks the rest; skipped ones are reported by reference.
     *
     * @param  Collection<int, Order>  $records
     * @param  callable(OrderWorkflow, Order): Order  $step
     */
    private static function runBulk(Collection $records, string $done, callable $step): void
    {
        $workflow = app(OrderWorkflow::class);
        $ok = 0;
        $skipped = [];
        foreach ($records as $order) {
            try {
                $step($workflow, $order);
                $ok++;
            } catch (OrderRuleViolation|AuthorizationException $e) {
                $skipped[] = $order->reference.': '.$e->getMessage();
            }
        }

        $note = Notification::make()->title($ok.' '.($ok === 1 ? 'order' : 'orders').' '.$done);
        if ($skipped === []) {
            $note->success();
        } else {
            $note->warning()->body(count($skipped).' skipped:<br>'.implode('<br>', array_map('e', array_slice($skipped, 0, 10)))
                .(count($skipped) > 10 ? '<br>…' : ''))->persistent();
        }
        $note->send();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
        ];
    }

    public static function actor(): User
    {
        /** @var User $actor */
        $actor = auth()->user();

        return $actor;
    }

    public static function paymentMethodLabel(Order $order): string
    {
        return match (true) {
            $order->payment_method === 'cod' => 'cash on delivery',
            $order->payment_plan === 'advance' => (Payment::GATEWAY_LABELS[$order->payment_method] ?? $order->payment_method).', delivery charge in advance',
            default => (Payment::GATEWAY_LABELS[$order->payment_method] ?? $order->payment_method).', full amount online',
        };
    }
}
