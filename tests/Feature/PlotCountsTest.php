<?php

namespace Tests\Feature;

use App\Filament\Resources\NumerahaResource\Pages\CreateNumeraha;
use App\Filament\Resources\NumerahaResource\Pages\EditNumeraha;
use App\Filament\Resources\NumerahaResource\Pages\ListNumerahas;
use App\Filament\Resources\NumerahaResource\Widgets\PlotCounts;
use App\Imports\MyNumerahaImport;
use App\Models\CustomerNumeraha;
use App\Models\Customers;
use App\Models\Numeraha;
use App\Models\Stage;
use App\Models\User;
use App\Support\PlotSidebarCounts;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Number;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class PlotCountsTest extends TestCase
{
    use DatabaseTransactions;

    private const SOLD = 'پلورل شوی نمری (ځمکی)';

    private const TEN = '10 بسوه ای';

    private string $code;

    private Stage $first;

    private Stage $second;

    /** @var array<string, Numeraha> */
    private array $plots = [];

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());

        // A unique code prefix, used as the table search, keeps live rows in the .env database out of every count.
        $this->code = 'PCT'.random_int(100000, 999999);
        $number = random_int(40000, 60000);
        $this->first = Stage::create(['number' => $number]);
        $this->second = Stage::create(['number' => $number + 1]);

        PlotSidebarCounts::withoutRefresh(function (): void {
            $customer = $this->customer();

            $this->plots = [
                'firstHdTenSold' => $this->plot($this->first, 'HD', self::TEN, '100'),
                'firstHdTen' => $this->plot($this->first, 'HD', self::TEN, '50.5'),
                'firstMdTen' => $this->plot($this->first, 'MD', self::TEN, '10'),
                'secondHdTen' => $this->plot($this->second, 'HD', self::TEN, '10'),
                'bare' => $this->plot(null, null, '5 بسوه ای', '10'),
            ];

            $this->sale($customer, $this->plots['firstHdTenSold'], '100', '80');
            $this->sale($customer, $this->plots['firstHdTenSold'], '50', '70');
        });
    }

    public function test_rows_match_stage_type_and_size_and_totals_match_the_rows(): void
    {
        $page = $this->listPage()
            ->set('tableFilters.stage.value', (string) $this->first->id)
            ->set('tableFilters.plot_type.value', 'HD')
            ->set('tableFilters.size.value', self::TEN)
            ->assertCanSeeTableRecords([$this->plots['firstHdTenSold'], $this->plots['firstHdTen']])
            ->assertCanNotSeeTableRecords([$this->plots['firstMdTen'], $this->plots['secondHdTen'], $this->plots['bare']]);

        $totals = $this->values($this->widget($page)->viewData('totals'));

        $this->assertSame($page->instance()->getFilteredTableQuery()->count(), $totals['ټولې نمرې']);
        $this->assertSame(2, $totals['ټولې نمرې']);
        $this->assertSame(1, $totals['پلورل شوې']);
        $this->assertSame(1, $totals['پاتې']);
        $this->assertSame('150.5 m²', $totals['ټوله مساحت']);
    }

    public function test_the_plot_list_page_renders_the_cards_and_the_filters(): void
    {
        // User is not a FilamentUser, so Filament only opens the panel when app.env is local.
        config(['app.env' => 'local']);

        $this->get('/admin/numerahas?tableSearch='.$this->code)
            ->assertOk()
            ->assertSee(['ټولې نمرې', 'باقي پیسې', $this->first->label, self::TEN.' (4)'])
            ->assertSee('plot-list-filter', false);
    }

    public function test_money_adds_every_sale_of_the_matching_plots(): void
    {
        $totals = $this->values($this->widget($this->listPage())->viewData('totals'));

        $this->assertSame(Number::currency(150, 'AFN', 'en'), $totals['ټولټال بیه']);
        $this->assertSame(Number::currency(150, 'AFN', 'en'), $totals['رسید پیسې']);
        $this->assertSame(Number::currency(0, 'AFN', 'en'), $totals['باقي پیسې']);
    }

    public function test_stage_cards_follow_the_sold_filter_and_ignore_stage_and_type(): void
    {
        $page = $this->listPage()
            ->set('tableFilters.'.self::SOLD.'.value', '0')
            ->set('tableFilters.plot_type.value', 'MD');

        $cards = $this->cards($this->widget($page));

        $this->assertSame(2, $cards[$this->first->label]['value']);
        $this->assertSame('پلورل شوې 0 · پاتې 2', $cards[$this->first->label]['description']);
        $this->assertSame(1, $cards[$this->second->label]['value']);
        $this->assertSame(1, $cards['بې پړاوه']['value']);
    }

    public function test_a_stage_card_click_resets_type_keeps_size_and_switches_to_type_cards(): void
    {
        $page = $this->listPage()
            ->set('tableFilters.plot_type.value', 'HD')
            ->set('tableFilters.size.value', self::TEN)
            ->dispatch('plot-list-filter', filter: 'stage', value: (string) $this->second->id);

        $this->assertSame((string) $this->second->id, $page->get('tableFilters.stage.value'));
        $this->assertNull($page->get('tableFilters.plot_type.value'));
        $this->assertSame(self::TEN, $page->get('tableFilters.size.value'));
        $page->assertCanSeeTableRecords([$this->plots['secondHdTen']])
            ->assertCanNotSeeTableRecords([$this->plots['firstHdTen']]);

        $cards = $this->cards($this->widget($page));
        $this->assertSame('ټول پړاوونه', array_key_first($cards));
        $this->assertCount(9, $cards);
        $this->assertSame(1, $cards['HD · لوړ تراکم']['value']);
        $this->assertSame(0, $cards['MD · منځنی تراکم']['value']);

        $page->dispatch('plot-list-filter', filter: 'plot_type', value: 'MD');
        $this->assertSame('MD', $page->get('tableFilters.plot_type.value'));

        $page->set('tableFilters.stage.value', (string) $this->first->id);
        $this->assertNull($page->get('tableFilters.plot_type.value'));
    }

    public function test_size_options_count_within_the_other_filters_and_ignore_the_size_choice(): void
    {
        $page = $this->listPage()
            ->set('tableFilters.stage.value', (string) $this->first->id)
            ->set('tableFilters.size.value', '5 بسوه ای');

        $options = $page->instance()->sizeOptionsWithCounts();

        $this->assertSame(self::TEN.' (3)', $options[self::TEN]);
        $this->assertSame('5 بسوه ای (0)', $options['5 بسوه ای']);
    }

    public function test_no_match_shows_zeros_and_clear_filters_resets(): void
    {
        $page = $this->listPage()->set('tableSearch', $this->code.'-nothing');

        $totals = $this->values($this->widget($page)->viewData('totals'));
        $this->assertSame(0, $totals['ټولې نمرې']);
        $this->assertSame(Number::currency(0, 'AFN', 'en'), $totals['ټولټال بیه']);

        $page->set('tableFilters.plot_type.value', 'HD')
            ->callTableAction('clearFilters');
        $this->assertNull($page->get('tableFilters.plot_type.value'));
        $this->assertSame('', (string) $page->get('tableSearch'));
    }

    public function test_create_requires_stage_and_type_but_an_old_plot_edits_and_imports_without_them(): void
    {
        Livewire::test(CreateNumeraha::class)
            ->fillForm(['Land_Area' => '10', 'numera_type' => self::TEN])
            ->call('create')
            ->assertHasFormErrors(['stage_id' => 'required', 'plot_type' => 'required']);

        Livewire::test(EditNumeraha::class, ['record' => $this->plots['bare']->getRouteKey()])
            ->call('save')
            ->assertHasNoFormErrors();

        PlotSidebarCounts::withoutRefresh(fn () => (new MyNumerahaImport)->collection(collect([
            ['20', $this->code.'-import', '2026-12-13', self::TEN],
        ])));

        $imported = Numeraha::query()->where('numera_id', $this->code.'-import')->firstOrFail();
        $this->assertNull($imported->stage_id);
        $this->assertNull($imported->plot_type);
    }

    public function test_a_stage_is_added_from_the_form_and_a_duplicate_number_is_refused(): void
    {
        $number = $this->second->number + 1;

        Livewire::test(CreateNumeraha::class)
            ->callFormComponentAction('stage_id', 'createOption', data: ['number' => $number])
            ->assertHasNoFormComponentActionErrors()
            ->assertFormSet(['stage_id' => Stage::query()->where('number', $number)->value('id')]);

        $this->assertSame(0, $this->cards($this->widget($this->listPage()))['پړاو '.$number]['value']);

        Livewire::test(CreateNumeraha::class)
            ->callFormComponentAction('stage_id', 'createOption', data: ['number' => $number])
            ->assertHasFormComponentActionErrors(['number' => 'unique']);
    }

    private function listPage(): Testable
    {
        return Livewire::test(ListNumerahas::class)->set('tableSearch', $this->code);
    }

    private function widget(Testable $page): Testable
    {
        return Livewire::test(PlotCounts::class, [
            'tableFilters' => $page->get('tableFilters'),
            'tableSearch' => $page->get('tableSearch'),
        ]);
    }

    /**
     * @param  list<Stat>  $stats
     * @return array<string, mixed>
     */
    private function values(array $stats): array
    {
        return collect($stats)->mapWithKeys(fn (Stat $stat): array => [(string) $stat->getLabel() => $stat->getValue()])->all();
    }

    /**
     * @return array<string, array{value: mixed, description: mixed}>
     */
    private function cards(Testable $widget): array
    {
        return collect($widget->viewData('cards'))
            ->mapWithKeys(fn (Stat $stat): array => [(string) $stat->getLabel() => ['value' => $stat->getValue(), 'description' => $stat->getDescription()]])
            ->all();
    }

    private function plot(?Stage $stage, ?string $type, string $size, string $area): Numeraha
    {
        return Numeraha::create([
            'numera_id' => $this->code.'-'.uniqid(),
            'numera_type' => $size,
            'stage_id' => $stage?->id,
            'plot_type' => $type,
            'Land_Area' => $area,
            'date' => '2026-12-13',
            'north' => 'سړک',
            'south' => 'سړک',
            'east' => 'سړک',
            'west' => 'سړک',
            'description' => 'test',
        ]);
    }

    private function customer(): Customers
    {
        return Customers::create([
            'name' => 'Test',
            'father_name' => 'Test',
            'grand_father_name' => 'Test',
            'province' => 'کابل',
            'village' => 'کابل',
            'tazkira' => '1400-0000-00000',
            'mobile_number' => '0799999999',
            'job' => 'test',
            'Customer_image' => 'test.png',
        ]);
    }

    private function sale(Customers $customer, Numeraha $plot, string $price, string $paid): void
    {
        CustomerNumeraha::create([
            'customer_id' => $customer->id,
            'numeraha_id' => $plot->id,
            'total_price' => $price,
            'payed_price' => $paid,
        ]);
    }
}
