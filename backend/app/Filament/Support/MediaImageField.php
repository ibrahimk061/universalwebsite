<?php

namespace App\Filament\Support;

use App\Domain\Media\Models\Media;
use Filament\Actions\Action;
use Filament\Forms\Components\ModalTableSelect;
use Filament\Support\Enums\Width;

/**
 * A media-library image field shown as a large preview (FlowTech product
 * image box): an empty dashed box says "Set product image"; clicking the box
 * or the picture opens the media library; "Remove" clears it. Stores the
 * media id, like MediaPicker::make().
 */
class MediaImageField extends ModalTableSelect
{
    protected string $emptyLabel = 'Set image';

    protected string $aspect = '1 / 1';

    protected bool $compact = false;

    /** Short action labels for small boxes (gallery grid). */
    public function compact(bool $compact = true): static
    {
        $this->compact = $compact;

        return $this;
    }

    public function emptyLabel(string $label): static
    {
        $this->emptyLabel = $label;

        return $this;
    }

    public function aspect(string $ratio): static
    {
        $this->aspect = $ratio;

        return $this;
    }

    public static function make(?string $name = null): static
    {
        /** @var static $field */
        $field = parent::make($name);

        return $field;
    }

    protected function setUp(): void
    {
        parent::setUp();
        MediaPicker::configureForId($this);
        $this->selectAction(fn (Action $action) => $action
            ->label(fn () => filled($this->getState()) ? ($this->compact ? 'Change' : 'Change image') : ($this->compact ? 'Choose' : 'Choose from media library'))
            ->link()->modalHeading('Media library')->modalWidth(Width::SevenExtraLarge));
        // "Remove" sits under the picture (FlowTech), not in the label row.
        $this->hintActions([]);
        $this->registerActions([
            Action::make('remove_media')->label('Remove image')->color('danger')->link()->size('sm')
                ->visible(fn (): bool => ! $this->isRequired() && ! $this->isDisabled() && filled($this->getState()))
                ->action(fn () => $this->state(null)->callAfterStateUpdated()),
        ]);
    }

    public function toEmbeddedHtml(): string
    {
        $state = $this->getState();
        $media = filled($state) ? Media::query()->find((int) $state) : null;
        $select = (! $this->isDisabled()) ? $this->getAction('select') : null;
        $id = $this->getId();
        $box = 'display:flex;width:100%;aspect-ratio:'.e($this->aspect).';border-radius:.5rem;overflow:hidden;cursor:pointer;align-items:center;justify-content:center;';

        ob_start(); ?>
        <div id="<?= e($id) ?>" role="group" aria-labelledby="<?= e($id) ?>-label" class="fi-media-image-field" x-data
             style="display:flex;flex-direction:column;gap:.4rem">
            <?php if ($media !== null) { ?>
                <button type="button" title="Click to change image"
                        x-on:click="$el.closest('.fi-media-image-field').querySelector('.fi-media-image-pick button')?.click()"
                        style="<?= $box ?>border:1px solid rgba(127,127,127,.25);background:rgba(127,127,127,.06);padding:0">
                    <img src="<?= e($media->url()) ?>" alt="<?= e($media->alt_text ?? '') ?>" loading="lazy"
                         style="width:100%;height:100%;object-fit:contain">
                </button>
                <p style="font-size:.75rem;opacity:.7;text-align:center;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($media->original_name) ?></p>
            <?php } else { ?>
                <button type="button"
                        x-on:click="$el.closest('.fi-media-image-field').querySelector('.fi-media-image-pick button')?.click()"
                        <?= $select === null ? 'disabled' : '' ?>
                        style="<?= $box ?>flex-direction:column;gap:.35rem;border:2px dashed rgba(127,127,127,.35);background:transparent;font-size:.8rem;opacity:.8">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" style="width:2rem;height:2rem;opacity:.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909M3.75 21h16.5A2.25 2.25 0 0 0 22.5 18.75V5.25A2.25 2.25 0 0 0 20.25 3H3.75A2.25 2.25 0 0 0 1.5 5.25v13.5A2.25 2.25 0 0 0 3.75 21Zm10.5-11.25h.008v.008h-.008V9.75Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"/></svg>
                    <span style="font-weight:600"><?= e($this->emptyLabel) ?></span>
                    <span style="font-size:.7rem;opacity:.75">Pick from media library</span>
                </button>
            <?php } ?>
            <?php if ($select !== null) { ?>
                <div class="fi-media-image-pick" style="display:flex;justify-content:center;gap:1rem;flex-wrap:wrap"><?= $select->toHtml() ?><?php
                $remove = $this->getAction('remove_media');
                echo $remove !== null && $remove->isVisible() ? $remove->toHtml() : ''; ?></div>
            <?php } ?>
        </div>
        <?php return $this->wrapEmbeddedHtml((string) ob_get_clean(), labelTag: 'div');
    }
}
