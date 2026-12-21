<?php

namespace App\Filament\Resources\Returns\Pages;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Returns\Enums\ReturnStatus;
use App\Domain\Returns\Exceptions\ReturnRuleViolation;
use App\Domain\Returns\Models\ReturnRequest;
use App\Domain\Returns\Services\ReturnService;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Returns\ReturnRequestResource;
use App\Support\Money\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;

/** Approve / reject a return and record its refund (D-9). ReturnService checks every rule again. */
class ViewReturnRequest extends ViewRecord
{
    protected static string $resource = ReturnRequestResource::class;

    protected function getHeaderActions(): array
    {
        $staff = OrderResource::actor();

        return [
            Action::make('approve')->label('Approve')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                ->visible(fn () => $this->return()->status === ReturnStatus::Requested && $staff->can(Permission::OrdersManage->value))
                ->modalDescription('Approve when the photos and reason are acceptable. Arrange the pickup with the customer, then record the refund once paid.')
                ->schema([Textarea::make('note')->label('Staff note (not shown to the customer)')->maxLength(1000)])
                ->action(fn (array $data) => $this->run(fn (ReturnService $s, ReturnRequest $r) => $s->approve($r, $staff, $data['note'] ?? null), 'Return approved')),
            Action::make('reject')->label('Reject')->icon(Heroicon::OutlinedXCircle)->color('danger')
                ->visible(fn () => $this->return()->status === ReturnStatus::Requested && $staff->can(Permission::OrdersManage->value))
                ->schema([Textarea::make('reason')->label('Reason (shown to the customer)')->required()->maxLength(500)])
                ->action(fn (array $data) => $this->run(fn (ReturnService $s, ReturnRequest $r) => $s->reject($r, $staff, (string) $data['reason']), 'Return rejected')),
            Action::make('refund')->label('Record refund')->icon(Heroicon::OutlinedBanknotes)->color('primary')
                ->visible(fn () => $this->return()->status === ReturnStatus::Approved && $staff->can(Permission::OrdersRefund->value))
                ->modalDescription(fn () => 'Record a refund you already paid. Up to '.Money::format(app(ReturnService::class)->maxRefund($this->return()))
                    .($this->return()->delivery_refundable ? ' (items + delivery charge).' : ' (items only; delivery is not refunded for this reason).'))
                ->fillForm(fn () => ['amount' => Money::toDecimal(app(ReturnService::class)->maxRefund($this->return()))])
                ->schema([
                    TextInput::make('amount')->label('Amount refunded')->prefix((string) config('store.currency_symbol'))->required(),
                    Select::make('method')->label('Paid by')->options(ReturnRequest::REFUND_METHODS)->required(),
                    TextInput::make('reference')->label('Transaction ID / reference')->required()->maxLength(100),
                ])
                ->requiresConfirmation()
                ->action(fn (array $data) => $this->run(
                    fn (ReturnService $s, ReturnRequest $r) => $s->recordRefund($r, $staff, (string) $data['amount'], (string) $data['method'], (string) $data['reference']),
                    'Refund recorded')),
        ];
    }

    private function return(): ReturnRequest
    {
        /** @var ReturnRequest $record */
        $record = $this->getRecord();

        return $record;
    }

    /** @param  callable(ReturnService, ReturnRequest): mixed  $change */
    private function run(callable $change, string $done): void
    {
        try {
            $change(app(ReturnService::class), $this->return());
        } catch (ReturnRuleViolation|AuthorizationException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            throw new Halt;
        }
        $this->refreshFormData([]);
        $this->record = $this->return()->fresh();
        Notification::make()->success()->title($done)->send();
    }
}
