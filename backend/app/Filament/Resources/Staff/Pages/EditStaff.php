<?php

namespace App\Filament\Resources\Staff\Pages;

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Exceptions\StaffRuleViolation;
use App\Domain\Identity\Services\StaffService;
use App\Filament\Resources\Staff\StaffResource;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class EditStaff extends EditRecord
{
    protected static string $resource = StaffResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var User $record */
        $record = $this->getRecord();
        $data['role_values'] = $record->getRoleNames()->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $record */
        /** @var User $actor */
        $actor = auth()->user();

        try {
            return app(StaffService::class)->update(
                $record,
                [
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => $data['password'] ?? null,
                    'is_active' => (bool) ($data['is_active'] ?? $record->is_active),
                ],
                array_map(fn (string $r) => StaffRole::from($r), $data['role_values'] ?? []),
                $actor,
            );
        } catch (StaffRuleViolation $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            throw new Halt;
        }
    }
}
