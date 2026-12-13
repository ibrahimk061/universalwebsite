<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Domain\Catalog\Exceptions\CategoryRuleViolation;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Services\CategoryService;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Categories\Schemas\CategoryForm;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditCategory extends EditRecord
{
    protected static string $resource = CategoryResource::class;

    /** Fields a content editor (content.manage without catalog.manage) may change. */
    private const CONTENT_FIELDS = ['intro_html', 'bottom_content_html', 'show_price_table', 'image_alt'];

    protected function getHeaderActions(): array
    {
        return [
            Action::make('delete')
                ->label('Delete')
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription('The category page will stop working and its URL will return 404. Sub-categories must be moved or deleted first.')
                ->visible(fn (Category $record) => auth()->user()?->can('delete', $record) ?? false)
                ->action(function (Category $record) {
                    try {
                        app(CategoryService::class)->delete($record);
                    } catch (CategoryRuleViolation $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();

                        throw new Halt;
                    }

                    Notification::make()->success()->title('Category deleted')->send();
                    $this->redirect(CategoryResource::getUrl('index'));
                }),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Category $record */
        if (! CategoryForm::canManageStructure()) {
            // Disabled fields are not submitted, but never trust the client.
            $data = array_intersect_key($data, array_flip(self::CONTENT_FIELDS));
        }

        try {
            return app(CategoryService::class)->update($record, $data);
        } catch (CategoryRuleViolation $e) {
            throw ValidationException::withMessages(['data.'.$e->field => $e->getMessage()]);
        }
    }
}
