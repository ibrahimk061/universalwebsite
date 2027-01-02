<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Exceptions\OrderRuleViolation;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\Shipment;
use App\Domain\Orders\Services\OrderWorkflow;
use App\Domain\Shipping\Couriers\CourierBookingService;
use App\Domain\Shipping\Couriers\CourierException;
use App\Filament\Resources\Orders\OrderResource;
use App\Support\Money\Money;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Order page with the workflow buttons (D-8). Buttons only appear for
 * moves the state machine allows; OrderWorkflow checks again on save.
 */
class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->statusAction('confirm', OrderStatus::Confirmed, 'Confirm', 'success', Heroicon::OutlinedCheckCircle,
                'Confirm only after you have called the customer and checked the items are in stock.'),
            $this->statusAction('process', OrderStatus::Processing, 'Start processing', 'info', Heroicon::OutlinedCog6Tooth),
            $this->statusAction('pack', OrderStatus::Packed, 'Mark packed', 'info', Heroicon::OutlinedArchiveBox),
            Action::make('book')->label('Book courier')->icon(Heroicon::OutlinedPaperAirplane)->color('primary')
                ->visible(fn () => $this->allows(OrderStatus::Shipped) && CourierBookingService::available() !== [])
                ->schema([
                    Select::make('courier')->options(fn () => CourierBookingService::available())
                        ->default(fn () => array_key_first(CourierBookingService::available()))->required(),
                ])
                ->modalDescription(fn () => 'Sends the parcel to the courier and marks the order shipped. COD amount: '
                    .Money::format($this->order()->payment_status === PaymentStatus::Paid ? 0 : $this->order()->amountDue()).'.')
                ->action(fn (array $data) => $this->book((string) $data['courier'])),
            Action::make('refreshCourier')->label('Refresh courier status')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                ->visible(fn () => $this->order()->latestShipment?->consignment_id !== null
                    && array_key_exists($this->order()->latestShipment->courier, CourierBookingService::BOOKABLE))
                ->action(function () {
                    try {
                        $status = app(CourierBookingService::class)->refresh($this->order()->latestShipment, OrderResource::actor());
                    } catch (CourierException|OrderRuleViolation|AuthorizationException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();

                        throw new Halt;
                    }
                    $this->record = $this->order()->fresh();
                    Notification::make()->success()->title('Courier status: '.str_replace('_', ' ', $status))->send();
                }),
            Action::make('ship')->label('Mark shipped')->icon(Heroicon::OutlinedTruck)->color('primary')
                ->visible(fn () => $this->allows(OrderStatus::Shipped))
                ->schema([
                    Select::make('courier')->options(Shipment::COURIERS)->required(),
                    TextInput::make('tracking_number')->label('Tracking / consignment number')->required()->maxLength(100),
                ])
                ->action(fn (array $data) => $this->run(
                    fn (OrderWorkflow $w, Order $o) => $w->ship($o, OrderResource::actor(), (string) $data['courier'], (string) $data['tracking_number']),
                    'Order marked as shipped')),
            $this->statusAction('deliver', OrderStatus::Delivered, 'Mark delivered', 'success', Heroicon::OutlinedHomeModern),
            Action::make('collect')->label('Cash collected')->icon(Heroicon::OutlinedBanknotes)->color('success')
                ->visible(fn () => $this->order()->amountDue() > 0
                    && in_array($this->order()->payment_status, [PaymentStatus::Unpaid, PaymentStatus::PartiallyPaid], true)
                    && in_array($this->order()->status, [OrderStatus::Shipped, OrderStatus::Delivered], true))
                ->requiresConfirmation()
                ->modalDescription(fn () => 'Record that '.Money::format($this->order()->amountDue()).' was collected'
                    .($this->order()->paid_amount > 0 ? ' (the rest after '.Money::format($this->order()->paid_amount).' paid online).' : ' (the full amount).'))
                ->action(fn () => $this->run(fn (OrderWorkflow $w, Order $o) => $w->markCodCollected($o, OrderResource::actor()), 'Payment recorded')),
            Action::make('label')->label('Courier label')->icon(Heroicon::OutlinedTag)->color('gray')
                ->url(fn () => route('filament.admin.orders.labels', ['orders' => $this->order()->reference]), shouldOpenInNewTab: true),
            Action::make('invoice')->label('Invoice')->icon(Heroicon::OutlinedPrinter)->color('gray')
                ->url(fn () => route('filament.admin.orders.invoice', ['order' => $this->order()->reference]), shouldOpenInNewTab: true),
            ActionGroup::make([
                $this->statusAction('hold', OrderStatus::OnHold, 'Put on hold', 'warning', Heroicon::OutlinedPauseCircle, null, true),
                $this->statusAction('returned', OrderStatus::Returned, 'Mark returned (refused)', 'danger', Heroicon::OutlinedArrowUturnLeft, null, true),
                Action::make('note')->label('Edit staff note')->icon(Heroicon::OutlinedPencilSquare)
                    ->fillForm(fn () => ['staff_note' => $this->order()->staff_note])
                    ->schema([Textarea::make('staff_note')->label('Staff note (not shown to the customer)')->maxLength(2000)->rows(4)])
                    ->action(fn (array $data) => $this->run(
                        fn (OrderWorkflow $w, Order $o) => $w->updateStaffNote($o, OrderResource::actor(), $data['staff_note'] ?? null), 'Note saved')),
                Action::make('cancel')->label('Cancel order')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn () => app(OrderWorkflow::class)->canCancel($this->order(), OrderResource::actor()))
                    ->requiresConfirmation()
                    ->modalDescription('Cancelling does not change stock status. If an item is sold out, also set it to out of stock.')
                    ->schema([Textarea::make('reason')->label('Reason')->required()->maxLength(255)])
                    ->action(fn (array $data) => $this->run(
                        fn (OrderWorkflow $w, Order $o) => $w->cancel($o, OrderResource::actor(), (string) $data['reason']), 'Order cancelled')),
            ])->label('More')->button()->color('gray'),
        ];
    }

    private function statusAction(string $name, OrderStatus $to, string $label, string $color, Heroicon $icon, ?string $description = null, bool $withNote = false): Action
    {
        $action = Action::make($name)->label($label)->color($color)->icon($icon)
            ->visible(fn () => $this->allows($to))
            ->requiresConfirmation()
            ->action(fn (array $data) => $this->run(
                fn (OrderWorkflow $w, Order $o) => $w->transition($o, $to, OrderResource::actor(), $data['note'] ?? null),
                'Order is now '.$to->label()));
        if ($description !== null) {
            $action->modalDescription($description);
        }
        if ($withNote) {
            $action->schema([TextInput::make('note')->label('Note')->maxLength(255)]);
        }

        return $action;
    }

    private function book(string $courier): void
    {
        try {
            $result = app(CourierBookingService::class)->book(collect([$this->order()]), $courier, OrderResource::actor());
        } catch (CourierException|AuthorizationException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            throw new Halt;
        }
        if ($result['failed'] !== []) {
            Notification::make()->danger()->title('Booking failed')->body(reset($result['failed']))->persistent()->send();

            throw new Halt;
        }
        $this->record = $this->order()->fresh();
        Notification::make()->success()->title('Booked. Tracking '.$this->order()->latestShipment?->tracking_number)->send();
    }

    private function allows(OrderStatus $to): bool
    {
        return in_array($to, OrderWorkflow::nextStatuses($this->order()), true)
            && (auth()->user()?->can('update', $this->order()) ?? false);
    }

    private function order(): Order
    {
        /** @var Order $order */
        $order = $this->getRecord();

        return $order;
    }

    /**
     * @param  callable(OrderWorkflow, Order): Order  $callback
     */
    private function run(callable $callback, string $success): void
    {
        try {
            $callback(app(OrderWorkflow::class), $this->order());
        } catch (OrderRuleViolation|AuthorizationException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            throw new Halt;
        }
        $this->record = $this->order()->fresh();
        Notification::make()->success()->title($success)->send();
    }
}
