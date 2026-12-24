<?php

namespace App\Providers\Filament;

use App\Filament\GlobalSearch\ContextualGlobalSearchProvider;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\SignatureProfile;
use App\Http\Middleware\AuthenticateFilament;
use App\Http\Middleware\EnsureModuleIsEnabled;
use App\Http\Middleware\SetWorkdeskLocale;
use App\Services\Scm\Access;
use Filament\Actions\Action;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
// untuk menampilkan menu ik dashboard
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
// end
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Vite;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('panel')
            ->brandName('Internal 9')
            ->brandLogo(fn () => view('filament.components.brand-logo-carousel'))
            ->brandLogoHeight('3.25rem')
            ->spa()
            ->globalSearch(ContextualGlobalSearchProvider::class)
            ->maxContentWidth(Width::Full)
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('17.5rem')
            ->collapsedSidebarWidth('5.25rem')
            ->darkMode(false)
            ->databaseNotifications()
            ->databaseNotificationsPolling(null)
            ->userMenuItems([
                Action::make('signature-profile')
                    ->label(fn (): string => __('Profile signature'))
                    ->url(fn () => SignatureProfile::getUrl())
                    ->visible(fn () => Access::signs(Auth::user())),
            ])
            ->colors([
                'primary' => Color::hex('#0073ea'),
                'success' => Color::hex('#00c875'),
                'warning' => Color::hex('#fdab3d'),
                'danger' => Color::hex('#e2445c'),
                'info' => Color::hex('#579bfc'),
                'gray' => Color::Slate,
            ])
            ->navigationGroups([
                NavigationGroup::make()->label('Master Data')->collapsed(),
                NavigationGroup::make()->label('Attendance Report')->collapsed(),
                NavigationGroup::make()->label('Surat')->collapsed(),
                NavigationGroup::make()->label('Reports'),
                NavigationGroup::make()->label('LTRO Management'),
                NavigationGroup::make()->label('ATK'),
                NavigationGroup::make()->label('Infrastruktur IT'),
                NavigationGroup::make()->label('Inventori'),
                NavigationGroup::make()->label('Permintaan'),
                NavigationGroup::make()->label('Pengadaan'),
                NavigationGroup::make()->label('Finance'),
                NavigationGroup::make()->label('Perjalanan Dinas')->collapsed(),
                NavigationGroup::make()->label('Meeting Room')->collapsed(),
                NavigationGroup::make()->label('Vehicle Booking')->collapsed(),
                NavigationGroup::make()->label('Notifications')->collapsed(),
                NavigationGroup::make()->label('Service Desk'),
                NavigationGroup::make()->label('Collaboration'),
                NavigationGroup::make()->label('Daily Reports'),
                NavigationGroup::make()->label('Pengaturan Sistem'),
            ])
            ->navigationItems([
                NavigationItem::make('Internal 9')
                    ->url('/dashboard')
                    ->icon('heroicon-o-squares-2x2')
                    ->sort(-10)
                    ->visible(fn (): bool => Auth::check() && Auth::user()->hasRole('system-admin')),
                NavigationItem::make('Portal APCA')
                    ->url('/portal-apca')
                    ->icon('heroicon-o-globe-alt')
                    ->sort(-9)
                    ->visible(fn (): bool => Auth::check()),
                NavigationItem::make('Kelola Konten Portal Apca Group')
                    ->url(fn (): string => \App\Filament\Pages\PortalApcaManage::getUrl())
                    ->icon('heroicon-o-document-plus')
                    ->sort(-8)
                    ->visible(fn (): bool => \App\Filament\Pages\PortalApcaManage::canAccess()),
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => (
                    config('broadcasting.default') === 'reverb'
                    && filled(config('broadcasting.connections.reverb.key'))
                    && (
                        file_exists(public_path('build/manifest.json'))
                        || file_exists(public_path('hot'))
                    )
                )
                    ? '<script>window.ikGlobalChatRealtime = '.
                        json_encode([
                            'enabled' => true,
                            'key' => config('broadcasting.connections.reverb.key'),
                            'host' => config('broadcasting.connections.reverb.options.host'),
                            'port' => config('broadcasting.connections.reverb.options.port'),
                            'scheme' => config('broadcasting.connections.reverb.options.scheme'),
                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT).
                        ';</script>'.
                        app(Vite::class)(['resources/js/global-chat.js'])->toHtml()
                    : '',
            )
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn (): string => (
                    (
                        file_exists(public_path('build/manifest.json'))
                        || file_exists(public_path('hot'))
                    )
                        ? app(Vite::class)(['resources/css/panel-bundle.css'])->toHtml()
                        : '<link rel="stylesheet" href="'.
                            asset('css/filament/admin/workdesk-theme.css').
                            '?v='.filemtime(public_path('css/filament/admin/workdesk-theme.css')).
                            '">'.
                            '<link rel="stylesheet" href="'.
                            asset('css/filament/admin/workdesk-ui-polish.css').
                            '?v='.filemtime(public_path('css/filament/admin/workdesk-ui-polish.css')).
                            '">'.
                            '<link rel="stylesheet" href="'.
                            asset('css/filament/admin/global-chat.css').
                            '?v='.filemtime(public_path('css/filament/admin/global-chat.css')).
                            '">'.
                            '<link rel="stylesheet" href="'.
                            asset('css/filament/admin/it-daily-monitoring.css').
                            '?v='.filemtime(public_path('css/filament/admin/it-daily-monitoring.css')).
                            '">'
                ).'<link rel="stylesheet" href="'.
                    asset('css/workdesk-workspace.css').
                    '?v='.filemtime(public_path('css/workdesk-workspace.css')).
                    '">',
            )
            ->renderHook(
                PanelsRenderHook::SCRIPTS_AFTER,
                fn (): string => '<script src="'.
                    asset('js/filament/admin/notification-drawer.js').
                    '?v='.filemtime(public_path('js/filament/admin/notification-drawer.js')).
                    '" defer></script>',
            )
            ->renderHook(
                PanelsRenderHook::GLOBAL_SEARCH_BEFORE,
                fn (): string => Auth::check()
                    ? view('filament.components.topbar-company-links')->render()
                    : '',
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_NAV_START,
                fn (): string => view('filament.components.workspace-icon-rail')->render(),
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_FOOTER,
                fn (): string => view('filament.components.sidebar-collapse-footer')->render(),
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_NAV_END,
                fn (): string => <<<'HTML'
                    <script>
                        (() => {
                            const navigationVersion = 'menu-access-navigation-v1'

                            if (localStorage.getItem('workdesk-navigation-version') === navigationVersion) {
                                return
                            }

                            localStorage.setItem(
                                'collapsedGroups',
                                JSON.stringify([
                                    'Master Data',
                                    'Attendance Report',
                                    'Surat',
                                    'Reports',
                                    'LTRO Management',
                                    'ATK',
                                    'Meeting Room',
                                    'Vehicle Booking',
                                    'Notifications',
                                    'Service Desk',
                                    'Collaboration',
                                    'Daily Reports',
                                ]),
                            )
                            localStorage.setItem('workdesk-navigation-version', navigationVersion)
                        })()
                    </script>
                    HTML,
            )
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                SetWorkdeskLocale::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                AuthenticateFilament::class,
                EnsureModuleIsEnabled::class,
            ]);
    }
}
