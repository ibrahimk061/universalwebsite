<?php

namespace App\Filament\Pages\Appearance;

use App\Domain\Appearance\Exceptions\AppearanceRuleViolation;
use App\Domain\Appearance\Services\AppearanceService;
use App\Domain\Identity\Enums\Permission;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Shared behaviour for the Appearance pages: access by permission, and the
 * Preview / Publish / Discard buttons every page shows (THEME_SYSTEM §2.2).
 */
abstract class AppearancePage extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Appearance';

    protected static Permission $permission = Permission::AppearanceManage;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_staff && $user->is_active && $user->can(static::$permission->value);
    }

    protected function actor(): User
    {
        /** @var User $actor */
        $actor = auth()->user();

        return $actor;
    }

    protected function service(): AppearanceService
    {
        return app(AppearanceService::class);
    }

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')->label('Preview draft')->icon(Heroicon::OutlinedEye)->color('gray')
                ->url(fn () => config('store.storefront_url').'/api/preview/?token='.$this->service()->previewToken($this->actor()), shouldOpenInNewTab: true),
            Action::make('discard')->label('Discard changes')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                ->visible(fn () => $this->service()->hasUnpublishedChanges())
                ->requiresConfirmation()->modalDescription('All unpublished Appearance changes will be lost.')
                ->action(function () {
                    $this->guard(fn () => $this->service()->discardDraft($this->actor()));
                    Notification::make()->success()->title('Draft discarded')->send();
                    $this->afterDraftChanged();
                }),
            Action::make('publish')->label('Publish')->icon(Heroicon::OutlinedRocketLaunch)
                ->visible(fn () => $this->actor()->can(Permission::AppearancePublish->value))
                ->disabled(fn () => ! $this->service()->hasUnpublishedChanges())
                ->requiresConfirmation()->modalDescription('The draft will go live on the storefront.')
                ->schema([TextInput::make('note')->label('What changed? (optional)')->maxLength(255)])
                ->action(function (array $data) {
                    $this->guard(fn () => $this->service()->publish($this->actor(), $data['note'] ?? null));
                    Notification::make()->success()->title('Published')->body('The storefront updates within a minute.')->send();
                }),
        ];
    }

    /** "menus.top_bar.items.0.children.1.url" → "Top bar › item 1 › item 2 › url" */
    private static function where(string $field): string
    {
        $parts = [];
        foreach (explode('.', $field) as $part) {
            if (in_array($part, ['menus', 'widgets', 'items', 'children', 'data'], true)) {
                continue;
            }
            $parts[] = ctype_digit($part) ? 'item '.((int) $part + 1) : str_replace('_', ' ', $part);
        }

        return 'Check: '.implode(' › ', $parts);
    }

    /** Pages with a form re-fill it here after the draft is replaced. */
    protected function afterDraftChanged(): void {}

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    protected function guard(callable $callback, bool $asFieldErrors = false): mixed
    {
        try {
            return $callback();
        } catch (AppearanceRuleViolation $e) {
            if ($asFieldErrors) {
                throw ValidationException::withMessages(['data.'.$e->field => $e->getMessage()]);
            }
            Notification::make()->danger()->title($e->getMessage())->body(self::where($e->field))->persistent()->send();

            throw new Halt;
        } catch (AuthorizationException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            throw new Halt;
        }
    }
}
