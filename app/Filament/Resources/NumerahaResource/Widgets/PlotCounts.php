<?php

namespace App\Filament\Resources\NumerahaResource\Widgets;

use App\Filament\Resources\NumerahaResource\Pages\ListNumerahas;
use App\Models\CustomerNumeraha;
use App\Models\Numeraha;
use App\Models\Stage;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Filament\Widgets\Widget;
use Illuminate\Support\Number;
use Throwable;

class PlotCounts extends Widget
{
    use InteractsWithPageTable;

    protected static string $view = 'filament.resources.numeraha-resource.widgets.plot-counts';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    protected function getTablePage(): string
    {
        return ListNumerahas::class;
    }

    /**
     * @return array{totals: list<Stat>, cards: list<Stat>}
     */
    protected function getViewData(): array
    {
        try {
            return [
                'totals' => $this->totals(),
                'cards' => blank($this->tableFilters['stage']['value'] ?? null) ? $this->stageCards() : $this->typeCards(),
            ];
        } catch (Throwable $e) {
            report($e);

            return [
                'totals' => [Stat::make('ټولې نمرې', '—')],
                'cards' => [],
            ];
        }
    }

    /**
     * @return list<Stat>
     */
    protected function totals(): array
    {
        $page = $this->getTablePageInstance();

        $plots = $page->filteredQueryWithout()
            ->toBase()
            ->selectRaw('count(*) as total, sum(case when '.ListNumerahas::SOLD_SQL.' then 1 else 0 end) as sold, sum(cast(numerahas.Land_Area as decimal(14,2))) as area')
            ->first();

        // Prices are stored as text; values that are not plain digits count as 0.
        $money = CustomerNumeraha::query()
            ->whereIn('numeraha_id', $page->filteredQueryWithout()->select('numerahas.id'))
            ->toBase()
            ->selectRaw('sum(cast(total_price as decimal(15,2))) as price, sum(cast(payed_price as decimal(15,2))) as paid')
            ->first();

        $total = (int) $plots->total;
        $sold = (int) $plots->sold;
        $price = (float) $money->price;
        $paid = (float) $money->paid;

        return [
            Stat::make('ټولې نمرې', $total),
            Stat::make('پلورل شوې', $sold)->color('success'),
            Stat::make('پاتې', $total - $sold)->color('warning'),
            Stat::make('ټوله مساحت', Number::format((float) $plots->area, maxPrecision: 2).' m²'),
            Stat::make('ټولټال بیه', $this->money($price)),
            Stat::make('رسید پیسې', $this->money($paid))->color('success'),
            Stat::make('باقي پیسې', $this->money($price - $paid))->color('danger'),
        ];
    }

    /**
     * @return list<Stat>
     */
    protected function stageCards(): array
    {
        $counts = $this->getTablePageInstance()->countsBy('numerahas.stage_id', ['stage', 'plot_type']);

        $cards = Stage::query()->orderBy('number')->get()
            ->map(fn (Stage $stage): Stat => $this->card($stage->label, $counts->get((string) $stage->id), 'stage', (string) $stage->id))
            ->all();

        if ($counts->has('none')) {
            $cards[] = $this->card('بې پړاوه', $counts->get('none'), 'stage', 'none');
        }

        return $cards;
    }

    /**
     * @return list<Stat>
     */
    protected function typeCards(): array
    {
        $counts = $this->getTablePageInstance()->countsBy('numerahas.plot_type', ['plot_type']);

        $cards = [$this->card('ټول پړاوونه', null, 'stage', null)->description('ټول پړاوونه وښیئ')->value('←')];

        foreach (Numeraha::plotTypeOptions() as $code => $label) {
            $cards[] = $this->card($label, $counts->get($code), 'plot_type', $code);
        }

        if ($counts->has('none')) {
            $cards[] = $this->card('بې ډوله', $counts->get('none'), 'plot_type', 'none');
        }

        return $cards;
    }

    /**
     * @param  array{total: int, sold: int}|null  $count
     */
    protected function card(string $label, ?array $count, string $filter, ?string $value): Stat
    {
        $total = $count['total'] ?? 0;
        $sold = $count['sold'] ?? 0;

        return Stat::make($label, $total)
            ->description('پلورل شوې '.$sold.' · پاتې '.($total - $sold))
            ->extraAttributes([
                'class' => 'cursor-pointer',
                'role' => 'button',
                'tabindex' => '0',
                'wire:click' => '$dispatch(\'plot-list-filter\', '.json_encode(['filter' => $filter, 'value' => $value]).')',
                'wire:keydown.enter' => '$dispatch(\'plot-list-filter\', '.json_encode(['filter' => $filter, 'value' => $value]).')',
            ]);
    }

    protected function money(float $amount): string
    {
        return Number::currency($amount, 'AFN', 'en');
    }
}
