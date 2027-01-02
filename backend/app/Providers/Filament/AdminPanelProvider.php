<?php

namespace App\Providers\Filament;

use App\Filament\Support\AdminNavigation;
use App\Filament\Support\AdminTheme;
use App\Http\Controllers\Admin\CourierLabelController;
use App\Http\Controllers\Admin\OrderInvoiceController;
use App\Http\Controllers\Admin\ReturnPhotoController;
use App\Http\Middleware\RequireTwoFactorForPrivilegedStaff;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationBuilder;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            // Full width: tables and the product editor use the whole screen (owner, 2026-12-21).
            ->maxContentWidth(Width::Full)
            ->profile(isSimple: false)
            ->brandName(fn (): string => (string) config('store.name'))
            // The store's own logo (Appearance → Design) when one is published.
            ->brandLogo(fn (): ?string => AdminTheme::logoUrl())
            ->darkModeBrandLogo(fn (): ?string => AdminTheme::logoUrl(dark: true))
            ->brandLogoHeight('2.5rem')
            // Two-factor (authenticator app) for staff; mandatory for Owner and Manager.
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: true)
            ->multiFactorAuthenticationRequiredMiddlewareName(RequireTwoFactorForPrivilegedStaff::class)
            ->navigation(fn (NavigationBuilder $builder): NavigationBuilder => AdminNavigation::build($builder))
            ->sidebarCollapsibleOnDesktop()
            ->renderHook(PanelsRenderHook::BODY_END, fn () => AdminNavigation::openActiveSectionScript())
            // Light/dark: Filament's mode plus a one-click top-bar switch (owner, 2026-12-26).
            ->darkMode(true)
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => AdminTheme::styles())
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => AdminTheme::toggle())
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authenticatedRoutes(function (): void {
                Route::get('/orders/{order}/invoice', OrderInvoiceController::class)
                    ->where('order', '[A-Z0-9\\-]{3,20}')->name('orders.invoice');
                Route::get('/orders/labels/print', CourierLabelController::class)->name('orders.labels');
                Route::get('/returns/photos/{photo}', ReturnPhotoController::class)->whereNumber('photo')->name('returns.photo');
            })
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
