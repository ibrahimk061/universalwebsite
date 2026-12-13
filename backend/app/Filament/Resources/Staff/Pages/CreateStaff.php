<?php

namespace App\Filament\Resources\Staff\Pages;

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Exceptions\StaffRuleViolation;
use App\Domain\Identity\Services\StaffService;
use App\Filament\Resources\Staff\StaffResource;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateStaff extends CreateRecord
{
    protected static string $resource = StaffResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            return app(StaffService::class)->create(
                ['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']],
                array_map(fn (string $r) => StaffRole::from($r), $data['role_values'] ?? []),
                $actor,
            );
        } catch (StaffRuleViolation $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            throw new Halt;
        }
    }
}
