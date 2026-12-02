<?php

namespace App\Filament\Widgets;

use App\Models\Numeraha;
use Carbon\Carbon;
use Filament\Widgets\ChartWidget;

class NumeraStatus extends ChartWidget
{
    protected static ?string $heading = 'د نمری (ځمکی) پلورل';

    protected static ?int $sort = 2;

    protected static ?string $pollingInterval = null;

    protected function getData(): array
    {
        $sold = array_fill(1, 12, 0);
        $unsold = array_fill(1, 12, 0);

        Numeraha::query()
            ->select(['id', 'created_at'])
            ->withExists('customers')
            ->whereBetween('created_at', [now()->startOfYear(), now()->endOfYear()])
            ->get()
            ->each(function (Numeraha $plot) use (&$sold, &$unsold): void {
                if ($plot->customers_exists) {
                    $sold[$plot->created_at->month]++;
                } else {
                    $unsold[$plot->created_at->month]++;
                }
            });

        return [
            'datasets' => [
                [
                    'label' => 'پلورل شوی نمری',
                    'data' => array_values($sold),
                    'borderColor' => 'rgba(54, 162, 235, 1)',
                    'backgroundColor' => 'rgba(54, 162, 235, 0.2)',
                ],
                [
                    'label' => 'پاتی نمری',
                    'data' => array_values($unsold),
                    'borderColor' => 'rgba(255, 99, 132, 1)',
                    'backgroundColor' => 'rgba(255, 99, 132, 0.2)',
                ],
            ],
            'labels' => array_map(fn (int $month): string => Carbon::create(null, $month, 1)->format('M'), range(1, 12)),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
