<?php

namespace App\Filament\Pages\Appearance;

use App\Domain\Appearance\Services\AppearanceService;
use App\Domain\Appearance\Services\ThemeRegistry;
use App\Filament\Resources\AppearanceVersions\AppearanceVersionResource;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Appearance → Overview: active theme, draft state and a short health check. */
class OverviewPage extends AppearancePage
{
    protected static ?string $slug = 'appearance';

    protected static ?string $title = 'Appearance';

    protected static ?string $navigationLabel = 'Overview';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?int $navigationSort = 1;

    public function content(Schema $schema): Schema
    {
        $service = $this->service();
        $live = $service->live();
        $themeName = app(ThemeRegistry::class)->find($live['theme'])['name'] ?? $live['theme'];
        $published = $service->latestPublished();
        $tz = (string) config('store.display_timezone');

        $checks = [];
        if ($live['design']['logo_media_id'] === null) {
            $checks[] = 'No logo is published. Add one on the Design page.';
        }
        if ($live['design']['favicon_media_id'] === null) {
            $checks[] = 'No favicon is published.';
        }
        foreach (AppearanceService::contrastIssues($live['design']['colors']) as $issue) {
            $checks[] = $issue;
        }

        return $schema->components([
            Section::make('Live site')->schema([
                Text::make('Theme: '.$themeName),
                Text::make($published === null
                    ? 'Nothing published yet: the storefront uses the theme defaults.'
                    : 'Last published '.$published->published_at?->setTimezone($tz)->format('d M Y, h:i A').' by '.($published->publisher->name ?? 'unknown').'.'),
                Text::make($service->hasUnpublishedChanges() ? 'You have unpublished changes.' : 'No unpublished changes.')
                    ->color($service->hasUnpublishedChanges() ? 'warning' : 'gray'),
                Actions::make([
                    Action::make('site')->label('View site')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                        ->url((string) config('store.storefront_url'), shouldOpenInNewTab: true),
                    Action::make('history')->label('Version history')->icon(Heroicon::OutlinedClock)->color('gray')
                        ->url(AppearanceVersionResource::getUrl('index')),
                ]),
            ]),
            Section::make('Health check')->schema(
                $checks === [] ? [Text::make('All good.')->color('success')]
                    : array_map(fn (string $c) => Text::make($c)->color('warning'), $checks),
            ),
        ]);
    }
}
