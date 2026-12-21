<?php

namespace App\Filament\Resources\Reviews;

use App\Domain\Reviews\Enums\ReviewStatus;
use App\Domain\Reviews\Models\ProductReview;
use App\Domain\Reviews\Services\ReviewService;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Review moderation (owner decision 2026-12-21): reviews from verified buyers
 * wait here until staff approve or reject them. Staff never edit the text.
 */
class ReviewResource extends Resource
{
    protected static ?string $model = ProductReview::class;

    protected static ?string $slug = 'reviews';

    protected static ?string $modelLabel = 'review';

    protected static ?string $navigationLabel = 'Reviews';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 20;

    public static function getNavigationBadge(): ?string
    {
        $pending = ProductReview::query()->where('status', ReviewStatus::Pending->value)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Waiting for approval';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product:id,name,slug', 'author:id,name,phone', 'orderItem.order:id,reference', 'moderator:id,name']))
            ->columns([
                TextColumn::make('product.name')->label('Product')->searchable()->limit(40),
                TextColumn::make('rating')->label('Rating')
                    ->formatStateUsing(fn (int $state) => str_repeat('★', $state).str_repeat('☆', 5 - $state))
                    ->description(fn (ProductReview $r) => "{$r->rating} of 5")->sortable(),
                TextColumn::make('body')->label('Review')->wrap()->lineClamp(4)
                    ->description(fn (ProductReview $r) => $r->title, position: 'above')->searchable(['title', 'body']),
                TextColumn::make('author.name')->label('Customer')
                    ->description(fn (ProductReview $r) => 'Order '.($r->orderItem?->order?->reference ?? '—')),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (ReviewStatus $state) => $state->label())
                    ->color(fn (ReviewStatus $state) => match ($state) {
                        ReviewStatus::Pending => 'warning', ReviewStatus::Approved => 'success', ReviewStatus::Rejected => 'danger',
                    })
                    ->description(fn (ProductReview $r) => $r->moderator !== null ? 'by '.$r->moderator->name : null),
                TextColumn::make('created_at')->label('Received')
                    ->dateTime(timezone: (string) config('store.display_timezone'))->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(ReviewStatus::options())->default(ReviewStatus::Pending->value),
                SelectFilter::make('rating')->options([5 => '5 stars', 4 => '4 stars', 3 => '3 stars', 2 => '2 stars', 1 => '1 star']),
            ])
            ->recordActions([
                self::action('approve', ReviewStatus::Approved),
                self::action('reject', ReviewStatus::Rejected),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    self::bulk('approveSelected', ReviewStatus::Approved),
                    self::bulk('rejectSelected', ReviewStatus::Rejected),
                ]),
            ])
            ->paginated([25, 50, 100]);
    }

    public static function getPages(): array
    {
        return ['index' => ListReviews::route('/')];
    }

    private static function action(string $name, ReviewStatus $to): Action
    {
        $approve = $to === ReviewStatus::Approved;

        return Action::make($name)->label($approve ? 'Approve' : 'Reject')
            ->icon($approve ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedXCircle)
            ->color($approve ? 'success' : 'danger')
            ->visible(fn (ProductReview $record) => $record->status !== $to)
            ->requiresConfirmation(! $approve)
            ->modalDescription($approve ? null : 'The review will be hidden from the store. The customer is not told.')
            ->action(function (ProductReview $record) use ($to) {
                self::moderate($record, $to, self::actor());
                Notification::make()->success()->title($to === ReviewStatus::Approved ? 'Review approved' : 'Review rejected')->send();
            });
    }

    private static function bulk(string $name, ReviewStatus $to): BulkAction
    {
        $approve = $to === ReviewStatus::Approved;

        return BulkAction::make($name)->label($approve ? 'Approve selected' : 'Reject selected')
            ->icon($approve ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedXCircle)
            ->color($approve ? 'success' : 'danger')
            ->requiresConfirmation()
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records) use ($to) {
                $actor = self::actor();
                $done = 0;
                $failed = [];
                foreach ($records as $record) {
                    try {
                        self::moderate($record, $to, $actor);
                        $done++;
                    } catch (\Throwable $e) {
                        $failed[] = "Review #{$record->getKey()}: ".$e->getMessage();
                    }
                }
                $n = Notification::make()->title("{$done} of {$records->count()} reviews ".($to === ReviewStatus::Approved ? 'approved' : 'rejected'));
                ($failed === [] ? $n->success() : $n->warning()->body(implode("\n", array_slice($failed, 0, 10)))->persistent())->send();
            });
    }

    private static function moderate(ProductReview $review, ReviewStatus $to, User $actor): void
    {
        $service = app(ReviewService::class);
        $to === ReviewStatus::Approved ? $service->approve($review, $actor) : $service->reject($review, $actor);
    }

    private static function actor(): User
    {
        /** @var User $actor */
        $actor = auth()->user();

        return $actor;
    }
}
