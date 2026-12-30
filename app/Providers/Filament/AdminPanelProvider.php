<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Backups;
use App\Http\Middleware\MapStoredPersianLocale;
use App\Livewire\CustomerFingerSearch;
use App\Livewire\FingerprintForm;
use App\Support\PlotSidebarCounts;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
use Filament\Navigation\NavigationItem;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Guava\FilamentKnowledgeBase\KnowledgeBasePlugin;
use Hasnayeen\Themes\Http\Middleware\SetTheme;
use Hasnayeen\Themes\ThemesPlugin;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Joaopaulolndev\FilamentEditProfile\FilamentEditProfilePlugin;
use Joaopaulolndev\FilamentEditProfile\Pages\EditProfilePage;
use Okeonline\FilamentArchivable\FilamentArchivablePlugin;
use pxlrbt\FilamentSpotlight\SpotlightPlugin;
use ShuvroRoy\FilamentSpatieLaravelBackup\FilamentSpatieLaravelBackupPlugin;
use TomatoPHP\FilamentPWA\FilamentPWAPlugin;
use TomatoPHP\FilamentSettingsHub\Facades\FilamentSettingsHub;
use TomatoPHP\FilamentSettingsHub\FilamentSettingsHubPlugin;
use TomatoPHP\FilamentSettingsHub\Services\Contracts\SettingHold;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->brandLogo('/images/logo/omarzay-logo.png')
            ->darkModeBrandLogo('/images/logo/omarzay-logo-white.png')
            ->brandLogoHeight('2.25rem')
            ->favicon('/images/logo/omarzay-icon.png')
            ->colors([
                'secondary' => Color::Blue,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            // ->sidebarFullyCollapsibleOnDesktop()
            ->sidebarCollapsibleOnDesktop()
            ->userMenuItems([
                'profile' => MenuItem::make()
                    ->url(fn (): string => EditProfilePage::getUrl()),
            ])
            ->navigationItems([
                NavigationItem::make('my-profile')
                    ->icon('heroicon-m-user')
                    ->label('زما پروفایل')
                    ->url(fn (): string => url('admin/my-profile'))
                    ->sort(10)
                    ->group('ډیټابیس مدیریان'),
                NavigationItem::make('Selled_numeraha')
                    ->icon('heroicon-m-map')
                    ->label('د پلورل شویو نمرو لیست')
                    ->isActiveWhen(fn () => request()->routeIs('filament.admin.resources.numerahas.index'))
                    ->url(fn (): string => url('admin/numerahas?tableFilters[%D9%BE%D9%84%D9%88%D8%B1%D9%84%20%D8%B4%D9%88%DB%8C%20%D9%86%D9%85%D8%B1%DB%8C%20(%DA%81%D9%85%DA%A9%DB%8C)][value]=1'))
                    ->sort(2)
                    ->badge(function (): ?string {
                        $counts = PlotSidebarCounts::read();

                        return $counts === null ? null : (string) $counts['sold'];
                    }),
                NavigationItem::make('remaining_numeraha')
                    ->icon('heroicon-o-map')
                    ->label('د پاتی نمرو لیست')
                    ->isActiveWhen(fn () => request()->routeIs('filament.admin.resources.numerahas.index'))
                    ->url(fn (): string => url('admin/numerahas?tableFilters[%D9%BE%D9%84%D9%88%D8%B1%D9%84%20%D8%B4%D9%88%DB%8C%20%D9%86%D9%85%D8%B1%DB%8C%20(%DA%81%D9%85%DA%A9%DB%8C)][value]=0'))
                    ->sort(3)
                    ->badge(function (): ?string {
                        $counts = PlotSidebarCounts::read();

                        return $counts === null ? null : (string) $counts['unsold'];
                    }),
            ])
            ->pages([
                Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                // Widgets\AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                MapStoredPersianLocale::class,
                DispatchServingFilamentEvent::class,
                SetTheme::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->plugins([
                FilamentEditProfilePlugin::make()
                    ->slug('my-profile')
                    ->setTitle('My Profile')
                    ->setNavigationLabel('My Profile')
                    ->setNavigationGroup('Group Profile')
                    ->setIcon('heroicon-o-user')
                    ->setSort(10)
                    ->canAccess(fn () => auth()->check())
                    ->customProfileComponents([FingerprintForm::class])
                    ->shouldRegisterNavigation(false)
                    ->shouldShowDeleteAccountForm(false)
                    ->shouldShowSanctumTokens(
                        condition: fn () => auth()->check() && auth()->user()->id === 1,
                    )->shouldShowBrowserSessionsForm(
                        fn () => auth()->check() && auth()->user()->id === 1,
                    )
                    ->shouldShowAvatarForm(),
                FilamentArchivablePlugin::make(),
                SpotlightPlugin::make(),
                FilamentSpatieLaravelBackupPlugin::make()
                    ->usingPage(Backups::class)
                    ->usingPolingInterval('10s')
                    ->timeout(120),
                FilamentPWAPlugin::make(),
                FilamentSettingsHubPlugin::make(),
                ThemesPlugin::make(),
                KnowledgeBasePlugin::make(),
            ])
            ->databaseNotifications()
            ->renderHook(
                PanelsRenderHook::TOPBAR_START,
                fn (): HtmlString => new HtmlString('<span class="hidden lg:block font-semibold text-gray-700 dark:text-gray-200" style="font-size:1.375rem;white-space:nowrap;">د عمرزی بڼ (ښارګوټی) د ډیټابیس سیستم ته ښه راغلاست</span>'),
            )
            ->renderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_AFTER,
                fn (): View => view('filament.fingerprint.login'),
            )
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn (): string => CustomerFingerSearch::isAvailable() ? view('filament.fingerprint.search-button')->render() : '',
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => CustomerFingerSearch::isAvailable() ? Blade::render("@livewire('customer-finger-search')") : '',
            )
            ->navigationGroups([
                'دپیرودونکو مدیریت',
                'مالی مدیریت',
                'ډیټابیس مدیریان',
                'Settings',
            ])
            ->bootUsing(fn () => FilamentSettingsHub::register([
                SettingHold::make()
                    ->label('بیک اپ')
                    ->icon('heroicon-o-cpu-chip')
                    ->route('filament.admin.pages.backups')
                    ->description('د ډیټابیس او فایلونو بیک اپ جوړول او ښکته کول')
                    ->group('سیستم'),
                SettingHold::make()
                    ->label('د فعالیتونو راپور')
                    ->icon('heroicon-o-clipboard-document-list')
                    ->route('filament.admin.resources.activity-logs.index')
                    ->description('د کاروونکو د ټولو فعالیتونو لیست')
                    ->group('سیستم'),
                SettingHold::make()
                    ->label('تظیمات')
                    ->icon('heroicon-m-cog')
                    ->route('filament.admin.pages.manage-footer')
                    ->description('د فوټر متن او لینکونه')
                    ->group('سیستم'),
                SettingHold::make()
                    ->label('ولسوالی او کلی')
                    ->icon('heroicon-m-map')
                    ->route('filament.admin.pages.manage-places')
                    ->description('نوې ولسوالی یا کلی زیاتول او حذف کول')
                    ->group('سیستم'),
            ]))
            ->font('Bahij Helvetica Neue', url: '/css/bahij-font.css', provider: LocalFontProvider::class);
    }
}
