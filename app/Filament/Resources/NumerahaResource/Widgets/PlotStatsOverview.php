<?php

namespace App\Filament\Resources\NumerahaResource\Widgets;

use App\Models\Numeraha;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PlotStatsOverview extends BaseWidget
{
    protected function getStats(): array
    {
        $types = ['HD', 'MD', 'LD'];
        $stats = [];

        foreach ($types as $type) {
            $query = Numeraha::where('numera_type', $type);
            $total = (clone $query)->count();
            $sold = (clone $query)->whereHas('customers')->count();
            $unsold = $total - $sold;

            $stats[] = Stat::make("ډول: {$type}", $total)
                ->description("پلورل شوی: {$sold} | پاتی: {$unsold}")
                ->descriptionIcon('heroicon-m-map')
                ->color($total > 0 ? 'success' : 'gray')
                ->url(route('filament.admin.resources.numerahas.index', ['tableFilters[numera_type][value]' => $type]));
        }

        return $stats;
    }
}
