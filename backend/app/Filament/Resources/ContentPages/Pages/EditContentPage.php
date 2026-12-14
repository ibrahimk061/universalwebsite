<?php

namespace App\Filament\Resources\ContentPages\Pages;

use App\Domain\Content\Enums\PageStatus;
use App\Domain\Content\Exceptions\PageRuleViolation;
use App\Domain\Content\Models\Page;
use App\Domain\Content\Services\PageService;
use App\Filament\Resources\ContentPages\ContentPageResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditContentPage extends EditRecord
{
    protected static string $resource = ContentPageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')
                ->label('View on store')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->url(fn (Page $record) => rtrim((string) config('store.storefront_url'), '/').$record->url(), shouldOpenInNewTab: true)
                ->visible(fn (Page $record) => $record->status === PageStatus::Published),
            Action::make('delete')
                ->label('Delete')
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription('The page will stop working and its URL will return 404. Remove it from menus first. To hide it for now, set it to Draft instead.')
                ->visible(fn (Page $record) => auth()->user()?->can('delete', $record) ?? false)
                ->action(function (Page $record) {
                    app(PageService::class)->delete($record);
                    Notification::make()->success()->title('Page deleted')->send();
                    $this->redirect(ContentPageResource::getUrl('index'));
                }),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Page $record */
        try {
            return app(PageService::class)->update($record, $data);
        } catch (PageRuleViolation $e) {
            throw ValidationException::withMessages(['data.'.$e->field => $e->getMessage()]);
        }
    }
}
