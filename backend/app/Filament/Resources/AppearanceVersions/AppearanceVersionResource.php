<?php

namespace App\Filament\Resources\AppearanceVersions;

use App\Domain\Appearance\Exceptions\AppearanceRuleViolation;
use App\Domain\Appearance\Models\AppearanceVersion;
use App\Domain\Appearance\Services\AppearanceService;
use App\Domain\Identity\Enums\Permission;
use App\Filament\Resources\AppearanceVersions\Pages\ListAppearanceVersions;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Published versions and backups, with Restore (rollback). */
class AppearanceVersionResource extends Resource
{
    protected static ?string $model = AppearanceVersion::class;

    protected static ?string $slug = 'appearance/versions';

    protected static ?string $modelLabel = 'appearance version';

    protected static ?string $navigationLabel = 'Version history';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Appearance';

    protected static ?int $navigationSort = 9;

    public static function table(Table $table): Table
    {
        $tz = (string) config('store.display_timezone');

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->where('status', '!=', AppearanceVersion::DRAFT)->with('publisher:id,name'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label('#'),
                TextColumn::make('status')->badge()->color(fn (string $state) => $state === 'published' ? 'success' : 'gray'),
                TextColumn::make('theme'),
                TextColumn::make('note')->placeholder('—')->wrap(),
                TextColumn::make('publisher.name')->label('By')->placeholder('—'),
                TextColumn::make('created_at')->label('When')->dateTime('d M Y, h:i A', $tz),
            ])
            ->recordActions([
                Action::make('restore')->label('Restore')->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->visible(fn () => auth()->user()?->can(Permission::AppearancePublish->value) ?? false)
                    ->requiresConfirmation()
                    ->modalDescription('This version is published again right away, and your draft is replaced by it.')
                    ->action(function (AppearanceVersion $record) {
                        /** @var User $actor */
                        $actor = auth()->user();
                        try {
                            app(AppearanceService::class)->rollback($record, $actor);
                        } catch (AppearanceRuleViolation|AuthorizationException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();

                            throw new Halt;
                        }
                        Notification::make()->success()->title('Version restored and published')->send();
                    }),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListAppearanceVersions::route('/')];
    }
}
