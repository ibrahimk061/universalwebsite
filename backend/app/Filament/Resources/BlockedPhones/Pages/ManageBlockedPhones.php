<?php

namespace App\Filament\Resources\BlockedPhones\Pages;

use App\Domain\Orders\Exceptions\OrderRuleViolation;
use App\Domain\Orders\Services\BlockedPhoneService;
use App\Filament\Resources\BlockedPhones\BlockedPhoneResource;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Exceptions\Halt;

class ManageBlockedPhones extends ManageRecords
{
    protected static string $resource = BlockedPhoneResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Block a number')->using(function (array $data) {
                try {
                    return app(BlockedPhoneService::class)->block($data, BlockedPhoneResource::actor());
                } catch (OrderRuleViolation $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();

                    throw new Halt;
                }
            }),
        ];
    }
}
