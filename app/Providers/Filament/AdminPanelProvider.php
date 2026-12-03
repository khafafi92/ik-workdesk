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
                PanelsRenderHook::USER_MENU_BEFORE,
                fn (): string => Auth::check()
                    ? '<a href="'.e(route('portal-apca.index')).'" class="fi-btn fi-btn-size-sm fi-color-gray inline-flex items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 shadow-sm transition hover:bg-gray-50 dark:border-white/10 dark:bg-white/5 dark:text-gray-200 dark:hover:bg-white/10">'
                        .'<svg class="h-4 w-4 text-primary-600 dark:text-primary-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9.004 9.004 0 0 0 8.716-6.747M12 21a9.004 9.004 0 0 1-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 0 1 7.843 4.582M12 3a8.997 8.997 0 0 0-7.843 4.582m15.686 0A11.953 11.953 0 0 1 12 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0 1 21 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0 1 12 16.5a17.92 17.92 0 0 1-8.716-2.247m0 0A8.966 8.966 0 0 1 3 12c0-1.264.26-2.466.732-3.558" /></svg>'
                        .'<span>Portal APCA</span>'
                        .'</a>'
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
