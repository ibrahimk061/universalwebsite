<?php

namespace App\Filament\Resources\VatRates\Pages;

use App\Domain\Tax\Exceptions\VatRuleViolation;
use App\Domain\Tax\Services\VatService;
use App\Filament\Resources\VatRates\VatRateResource;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Exceptions\Halt;

class ManageVatRates extends ManageRecords
{
    protected static string $resource = VatRateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->using(fn (array $data) => self::guard(
                fn () => app(VatService::class)->save(null, $data, VatRateResource::actor()))),
        ];
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function guard(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (VatRuleViolation $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            throw new Halt;
        }
    }
}
