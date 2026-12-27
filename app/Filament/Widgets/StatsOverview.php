<?php

namespace App\Filament\Widgets;

use App\Models\CustomerNumeraha;
use App\Models\Customers;
use App\Models\Finance;
use App\Models\Numeraha;
use App\Support\PlotSidebarCounts;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends BaseWidget
{
    protected static ?string $pollingInterval = null;

    protected static bool $isLazy = true;

    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $counts = PlotSidebarCounts::read();
        // A dash, not 0, while the pair is being rebuilt: 0 would read as a real count.
        $soldCount = $counts['sold'] ?? '—';
        $unsoldCount = $counts['unsold'] ?? '—';

        return [
            Stat::make('ټولټال پیرودونکي', Customers::count())
                ->description('په سیستم کې ثبت شوي پیرودونکي')
                ->descriptionIcon('heroicon-m-users')
                ->chart([2, 5, 8, 12, 15, 18, 22, 28, 35, 42, 50, Customers::count()])
                ->color('success'),

            Stat::make('ټولې نمرې (ځمکې)', Numeraha::count())
                ->description('د ځمکو ټولټال نمري')
                ->descriptionIcon('heroicon-m-map')
                ->chart([10, 20, 30, 40, 50, 60, 70, 80, 90, 100, 110, Numeraha::count()])
                ->color('info'),

            Stat::make('پلورل شوې نمرې', $soldCount)
                ->description('خرڅې شوې ځمکې او نمرې')
                ->descriptionIcon('heroicon-m-check-badge')
                ->chart([1, 3, 6, 10, 15, 20, 25, 30, 40, 50, 60, (int) $soldCount])
                ->color('success'),

            Stat::make('پاتې نمرې', $unsoldCount)
                ->description('تر اوسه نه پلورل شوې نمرې')
                ->descriptionIcon('heroicon-m-clock')
                ->chart([5, 10, 15, 20, 25, 30, 25, 20, 15, 10, 5, (int) $unsoldCount])
                ->color('warning'),

            Stat::make('مالي لګښتونه', Finance::count())
                ->description('ټول ثبت شوي مالي لګښتونه')
                ->descriptionIcon('heroicon-m-banknotes')
                ->chart([2, 4, 3, 5, 7, 6, 8, 9, 6, 4, 7, Finance::count()])
                ->color('danger'),

            Stat::make('ټول قراردادونه / پلور', CustomerNumeraha::count())
                ->description('د پیرودونکو او نمرو قراردادونه')
                ->descriptionIcon('heroicon-m-document-text')
                ->chart([1, 2, 4, 7, 10, 14, 18, 22, 27, 32, 38, CustomerNumeraha::count()])
                ->color('info'),
        ];
    }
}
