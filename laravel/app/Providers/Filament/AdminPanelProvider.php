<?php

namespace App\Providers\Filament;

use App\Filament\Support\InitialsAvatar;
use App\Http\Middleware\PanelLocale;
use Filament\Actions\Action;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    /** The brass of the website, in the steps the panel needs. */
    private const BRASS = [
        50 => '#faf6ef', 100 => '#f2e9d9', 200 => '#e5d3b3', 300 => '#d4b885', 400 => '#bf9a5e', 500 => '#7a5c2e',
        600 => '#6f5329', 700 => '#5d4522', 800 => '#4a371b', 900 => '#3a2b16', 950 => '#241a0c',
    ];

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->profile(isSimple: false)
            ->brandName('RE DECOR & MORE')
            ->brandLogo(asset('brand/logo-ink.svg'))
            ->darkModeBrandLogo(asset('brand/logo-light.svg'))
            ->brandLogoHeight('2.75rem')
            ->favicon(asset('favicon.svg'))
            ->defaultAvatarProvider(InitialsAvatar::class)
            ->colors(['primary' => self::BRASS, 'gray' => Color::Zinc])
            ->font('Plex Arabic', url: asset('css/panel.css').'?v='.substr(md5_file(public_path('css/panel.css')) ?: '0', 0, 8), provider: LocalFontProvider::class)
            ->maxContentWidth(Width::Full)
            ->sidebarCollapsibleOnDesktop()
            ->globalSearch(false)
            ->unsavedChangesAlerts()
            ->navigationGroups([
                NavigationGroup::make('الشغل اليومي'),
                NavigationGroup::make('المحتوى'),
                NavigationGroup::make('إدخال بالجملة'),
                NavigationGroup::make('الموقع'),
                NavigationGroup::make('النظام')->collapsed(),
            ])
            ->navigationItems([
                NavigationItem::make('معاينة الموقع بالمحتوى غير المنشور')->url('/admin/preview')->icon(Heroicon::OutlinedEye)->group('الشغل اليومي')->sort(9),
            ])
            ->userMenuItems([
                Action::make('site')->label('افتح الموقع')->url('/')->icon(Heroicon::OutlinedGlobeAlt)->openUrlInNewTab(),
            ])
            ->discoverResources(app_path('Filament/Resources'), 'App\\Filament\\Resources')
            ->discoverPages(app_path('Filament/Pages'), 'App\\Filament\\Pages')
            ->discoverWidgets(app_path('Filament/Widgets'), 'App\\Filament\\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->middleware([PanelLocale::class], isPersistent: true)
            ->authMiddleware([Authenticate::class])
            ->authenticatedRoutes(fn () => require base_path('routes/panel.php'));
    }
}
