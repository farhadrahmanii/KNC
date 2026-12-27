<?php

namespace App\Providers;

use App\Models\CustomerNumeraha;
use App\Models\Numeraha;
use App\Support\PlotSidebarCounts;
use BezhanSalleh\FilamentLanguageSwitch\LanguageSwitch;
use Filament\FontProviders\LocalFontProvider;
use Guava\FilamentKnowledgeBase\Filament\Panels\KnowledgeBasePanel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {

        KnowledgeBasePanel::configureUsing(
            fn (KnowledgeBasePanel $panel) => $panel
                ->viteTheme('resources/css/filament/admin/theme.css') // your filament vite theme path here
                ->font('Bahij Helvetica Neue', url: '/css/bahij-font.css', provider: LocalFontProvider::class)
                ->brandLogo('/images/logo/omarzay-logo.png')
                ->darkModeBrandLogo('/images/logo/omarzay-logo-white.png')
                ->brandLogoHeight('2.25rem')
                ->favicon('/images/logo/omarzay-icon.png')
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        LanguageSwitch::configureUsing(function (LanguageSwitch $switch) {
            $switch
                ->locales(['fa', 'en', 'ps'])
                ->labels([
                    'fa' => 'فارسی',
                    'en' => 'English',
                    'ps' => 'پښتو',
                ]);
        });
        Schema::defaultStringLength(191);

        // nginx terminates TLS and does not tell PHP. Asset links would be
        // http://, and Livewire's signed upload URL would not match the
        // request, so photos fail with "failed to upload".
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');

            if ($this->app->bound('request')) {
                $this->app['request']->server->set('HTTPS', 'on');
            }
        }

        $this->listenForPlotSidebarCounts();
    }

    private function listenForPlotSidebarCounts(): void
    {
        $refresh = function (): void {
            if (PlotSidebarCounts::isPaused()) {
                return;
            }

            try {
                DB::afterCommit(static function (): void {
                    PlotSidebarCounts::rebuild();
                });
            } catch (Throwable) {
                // A missed recount must not undo the plot or the sale.
            }
        };

        Numeraha::saved(function (Numeraha $numeraha) use ($refresh): void {
            if ($numeraha->wasRecentlyCreated || $numeraha->wasChanged('archived_at')) {
                $refresh();
            }
        });

        // archive() writes archived_at with a query, so saved does not run.
        Numeraha::archived(function () use ($refresh): void {
            $refresh();
        });

        Numeraha::unArchived(function () use ($refresh): void {
            $refresh();
        });

        Numeraha::deleted(function () use ($refresh): void {
            $refresh();
        });

        CustomerNumeraha::saved(function () use ($refresh): void {
            $refresh();
        });

        CustomerNumeraha::deleted(function () use ($refresh): void {
            $refresh();
        });
    }
}
