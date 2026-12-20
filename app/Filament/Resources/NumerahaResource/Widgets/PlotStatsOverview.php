<?php

namespace App\Filament\Resources\NumerahaResource\Widgets;

use App\Filament\Resources\NumerahaResource;
use App\Models\Numeraha;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class PlotStatsOverview extends BaseWidget
{
    /**
     * Plot types shown as cards: type => [icon, color].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const TYPES = [
        'HD' => ['heroicon-o-building-office-2', 'info'],
        'MD' => ['heroicon-o-building-office', 'warning'],
        'LD' => ['heroicon-o-home-modern', 'success'],
    ];

    protected static ?string $pollingInterval = null;

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        $stats = [
            $this->makeStat(
                label: 'ټولی نمری',
                query: Numeraha::query(),
                icon: 'heroicon-o-map',
                color: 'primary',
                url: NumerahaResource::getUrl('index'),
            ),
        ];

        foreach (self::TYPES as $type => [$icon, $color]) {
            $stats[] = $this->makeStat(
                // <bdi> keeps the Latin code on the correct side of the colon in RTL.
                label: new HtmlString('نوعیت: <bdi>'.e($type).'</bdi>'),
                query: Numeraha::query()->ofType($type),
                icon: $icon,
                color: $color,
                url: NumerahaResource::getUrl('index', ['tableFilters[numera_type][value]' => $type]),
            );
        }

        return $stats;
    }

    private function makeStat(string|Htmlable $label, Builder $query, string $icon, string $color, string $url): Stat
    {
        $total = (clone $query)->count();
        $sold = (clone $query)->whereHas('customers')->count();
        $unsold = $total - $sold;
        $soldPercent = $total > 0 ? (int) round($sold / $total * 100) : 0;

        return Stat::make($label, number_format($total))
            ->icon($icon)
            ->description(
                $total > 0
                    ? sprintf('%d٪ پلورل شوی · %s پاتی', $soldPercent, number_format($unsold))
                    : 'تر اوسه هیڅ نمره نشته'
            )
            ->descriptionIcon($sold > 0 ? 'heroicon-m-check-badge' : 'heroicon-m-clock')
            ->color($total > 0 ? $color : 'gray')
            ->url($url)
            ->extraAttributes([
                'title' => sprintf('ټولی: %s · پلورل شوی: %s · پاتی: %s', number_format($total), number_format($sold), number_format($unsold)),
                'class' => 'transition hover:ring-2 hover:ring-primary-500/40',
            ]);
    }
}
