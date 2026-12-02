<?php

namespace App\Filament\Widgets;

use App\Models\Numeraha;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Filament\Widgets\ChartWidget;

class NumeraChart extends ChartWidget
{
    protected static ?string $heading = 'د نمرو (ځمکو) ثبت ';

    protected static ?int $sort = 2;

    protected static ?string $pollingInterval = null;

    protected function getData(): array
    {
        $registered = array_fill(1, 12, 0);

        Numeraha::query()
            ->whereBetween('created_at', [now()->startOfYear(), now()->endOfYear()])
            ->pluck('created_at')
            ->each(function (CarbonInterface $createdAt) use (&$registered): void {
                $registered[$createdAt->month]++;
            });

        return [
            'datasets' => [
                [
                    'label' => 'نمره (ځمکی) د میاشتی په اساس',
                    'data' => array_values($registered),
                ],
            ],
            'labels' => array_map(fn (int $month): string => Carbon::create(null, $month, 1)->format('M'), range(1, 12)),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
