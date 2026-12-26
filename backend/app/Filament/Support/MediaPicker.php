<?php

namespace App\Filament\Support;

use App\Domain\Media\Models\Media;
use App\Domain\Media\Services\MediaService;
use Filament\Actions\Action;
use Filament\Forms\Components\ModalTableSelect;
use Illuminate\Support\HtmlString;

/**
 * One image field that opens the media library (folders, search, upload) in a
 * modal. Every admin image field uses this, so staff always pick from the
 * library instead of uploading loose files per form.
 */
final class MediaPicker
{
    /** Stores the media id (appearance documents, sections, banners). */
    public static function make(string $name): ModalTableSelect
    {
        return self::configureForId(ModalTableSelect::make($name));
    }

    /** Media-id configuration, shared with MediaImageField (large preview). */
    public static function configureForId(ModalTableSelect $field): ModalTableSelect
    {
        return self::configure($field)
            ->getOptionLabelUsing(fn ($value) => self::label(filled($value) ? Media::query()->find((int) $value) : null))
            ->dehydrateStateUsing(fn ($state) => filled($state) ? (int) $state : null);
    }

    /**
     * Stores the file path on the media disk, for models that keep an image
     * path column (category image, brand logo). The form works with the media
     * id; the path is resolved on save.
     */
    public static function path(string $name): ModalTableSelect
    {
        return self::base($name)
            ->afterStateHydrated(function (ModalTableSelect $component, $state): void {
                $component->state(is_string($state) && $state !== ''
                    ? Media::query()->where('disk', MediaService::DISK)->where('path', $state)->value('id')
                    : null);
            })
            ->getOptionLabelUsing(fn ($value) => self::label(filled($value) ? Media::query()->find((int) $value) : null))
            ->dehydrateStateUsing(fn ($state) => filled($state) ? Media::query()->whereKey((int) $state)->value('path') : null);
    }

    private static function base(string $name): ModalTableSelect
    {
        return self::configure(ModalTableSelect::make($name));
    }

    private static function configure(ModalTableSelect $field): ModalTableSelect
    {
        return $field
            ->tableConfiguration(MediaPickerTable::class)
            ->selectAction(fn (Action $action) => $action->label('Choose from media library')->modalHeading('Media library'))
            ->hintAction(
                Action::make('remove_image')->label('Remove')->color('danger')->link()
                    ->visible(fn (ModalTableSelect $component): bool => ! $component->isRequired() && ! $component->isDisabled() && filled($component->getState()))
                    ->action(fn (ModalTableSelect $component) => $component->state(null)->callAfterStateUpdated()),
            );
    }

    private static function label(?Media $media): ?HtmlString
    {
        return $media === null ? null : new HtmlString(MediaOptions::label($media));
    }
}
