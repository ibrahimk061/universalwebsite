<?php

namespace App\Filament\Resources\ShippingClasses\Pages;

use App\Domain\Shipping\Exceptions\ShippingRuleViolation;
use App\Domain\Shipping\Services\ShippingService;
use App\Filament\Resources\ShippingClasses\ShippingClassResource;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Exceptions\Halt;

class ManageShippingClasses extends ManageRecords
{
    protected static string $resource = ShippingClassResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->using(function (array $data) {
                /** @var User $actor */
                $actor = auth()->user();

                return self::guard(fn () => app(ShippingService::class)->saveClass(null, $data, $actor));
            }),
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
        } catch (ShippingRuleViolation $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            throw new Halt;
        }
    }
}
