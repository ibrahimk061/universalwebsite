<?php

namespace App\Filament\Resources\BlogPosts\Pages;

use App\Domain\Content\Exceptions\PageRuleViolation;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Services\BlogPostService;
use App\Filament\Resources\BlogPosts\BlogPostResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditBlogPost extends EditRecord
{
    protected static string $resource = BlogPostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')
                ->label('View on store')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->url(fn (BlogPost $record) => rtrim((string) config('store.storefront_url'), '/').$record->url(), shouldOpenInNewTab: true)
                ->visible(fn (BlogPost $record) => $record->isVisible()),
            Action::make('delete')
                ->label('Delete')
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription('The post will stop working and its URL will return 404. To hide it for now, set it to Draft instead.')
                ->visible(fn (BlogPost $record) => auth()->user()?->can('delete', $record) ?? false)
                ->action(function (BlogPost $record) {
                    app(BlogPostService::class)->delete($record);
                    Notification::make()->success()->title('Post deleted')->send();
                    $this->redirect(BlogPostResource::getUrl('index'));
                }),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var BlogPost $record */
        try {
            return app(BlogPostService::class)->update($record, $data);
        } catch (PageRuleViolation $e) {
            throw ValidationException::withMessages(['data.'.$e->field => $e->getMessage()]);
        }
    }
}
