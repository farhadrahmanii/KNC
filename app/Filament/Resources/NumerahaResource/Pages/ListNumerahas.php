<?php

namespace App\Filament\Resources\NumerahaResource\Pages;

use App\Filament\Resources\NumerahaResource;
use App\Filament\Resources\NumerahaResource\Widgets\PlotCounts;
use App\Imports\MyNumerahaImport;
use App\Models\Numeraha;
use Filament\Actions;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;
use Throwable;

class ListNumerahas extends ListRecords
{
    use ExposesTableToWidgets;

    /** Same rule as the sold filter and the sidebar: `whereHas('customers')`. */
    public const SOLD_SQL = 'exists (select 1 from customer_numerahas inner join customers on customers.id = customer_numerahas.customer_id where customer_numerahas.numeraha_id = numerahas.id)';

    protected static string $resource = NumerahaResource::class;

    protected static ?string $title = 'لیست د ټولو نمرو (ځمکو)';

    /** @var array<string, array<string, string>> */
    protected array $sizeOptionsMemo = [];

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make()
                ->label('دپیرودونکو لیست')
                ->url('customers')
                ->color('success'),
            Actions\ViewAction::make()
                ->label('پلورل شوی ځمکی')
                ->url('numerahas?tableFilters[پلورل%20شوی%20نمری%20(ځمکی)][value]=1')
                ->color('danger'),
            Actions\ViewAction::make()
                ->label('پاتی نمری (ځمکی)')
                ->url('numerahas?tableFilters[پلورل%20شوی%20نمری%20(ځمکی)][value]=0')
                ->color('warning'),
            // Actions\CreateAction::make()
            //     ->label('د نوی نمری پلورل')
            //     ->extraAttributes([
            //         'x-ref' => 'create_button', // Reference for the button
            //     ]),
            \EightyNine\ExcelImport\ExcelImportAction::make()
                // ->color("primary")
                ->icon('heroicon-o-arrow-up-tray')
                // ->successMessage("Data imported successfully!")
                ->label('اپلوډ کړی')
                ->use(MyNumerahaImport::class),
            Actions\CreateAction::make()
                ->label('نوی نمره ثبت کړی'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            PlotCounts::class,
        ];
    }

    /**
     * The table's own filtered and searched query, with the named filters switched off.
     */
    public function filteredQueryWithout(string ...$filters): Builder
    {
        $state = $this->tableFilters;

        foreach ($filters as $filter) {
            $this->tableFilters[$filter] = ['value' => null];
        }

        try {
            return $this->getFilteredTableQuery()->reorder();
        } finally {
            $this->tableFilters = $state;
        }
    }

    /**
     * Plot and sold counts per value of one column, `null` values under the key `none`.
     *
     * @param  list<string>  $without
     * @return Collection<string, array{total: int, sold: int}>
     */
    public function countsBy(string $column, array $without): Collection
    {
        return $this->filteredQueryWithout(...$without)
            ->toBase()
            ->selectRaw("{$column} as count_key, count(*) as total, sum(case when ".self::SOLD_SQL.' then 1 else 0 end) as sold')
            ->groupBy($column)
            ->get()
            ->mapWithKeys(fn (object $row): array => [
                (string) ($row->count_key ?? 'none') => ['total' => (int) $row->total, 'sold' => (int) $row->sold],
            ]);
    }

    /**
     * @return array<string, string>
     */
    public function sizeOptionsWithCounts(): array
    {
        $key = md5(serialize([$this->tableFilters, $this->tableSearch]));

        if (isset($this->sizeOptionsMemo[$key])) {
            return $this->sizeOptionsMemo[$key];
        }

        try {
            $counts = $this->countsBy('numerahas.numera_type', ['size']);
        } catch (Throwable $e) {
            report($e);
            $counts = null;
        }

        $label = fn (string $text, string $value): string => $text.' ('.($counts === null ? '—' : ($counts[$value]['total'] ?? 0)).')';

        return $this->sizeOptionsMemo[$key] = collect(Numeraha::SIZES)
            ->map(fn (string $text, string $value): string => $label($text, $value))
            ->put('none', $label('بې اندازې', 'none'))
            ->all();
    }

    #[On('plot-list-filter')]
    public function filterFromCountCard(string $filter, ?string $value = null): void
    {
        if ($filter === 'stage') {
            $this->tableFilters['stage'] = ['value' => $value];
            $this->tableFilters['plot_type'] = ['value' => null];
        } elseif ($filter === 'plot_type') {
            $this->tableFilters['plot_type'] = ['value' => $value];
        } else {
            return;
        }

        $this->handleTableFilterUpdates();
    }
}
