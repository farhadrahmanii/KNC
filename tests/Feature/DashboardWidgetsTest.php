<?php

namespace Tests\Feature;

use App\Filament\Widgets\NumeraChart;
use App\Filament\Widgets\NumeraStatus;
use App\Filament\Widgets\StatsOverview;
use App\Models\CustomerNumeraha;
use App\Models\Customers;
use App\Models\Numeraha;
use App\Support\PlotSidebarCounts;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use Tests\TestCase;

class DashboardWidgetsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resetCounts();
    }

    protected function tearDown(): void
    {
        $this->resetCounts();

        parent::tearDown();
    }

    public function test_charts_bucket_this_years_plots_by_month_with_one_query_each(): void
    {
        // A far year keeps live rows in the .env database out of the buckets; the 31st catches month overflow.
        $this->travelTo(Carbon::create(2037, 3, 31, 12, 0, 0, 'Asia/Kabul'));

        PlotSidebarCounts::withoutRefresh(function (): void {
            $customer = $this->customer();

            $soldOnce = $this->plot(Carbon::create(2037, 2, 10));
            $soldTwice = $this->plot(Carbon::create(2037, 2, 28, 23, 59));
            $this->plot(Carbon::create(2037, 4, 1));
            $this->plot(Carbon::create(2037, 1, 1, 0, 10));
            $this->plot(Carbon::create(2037, 12, 31, 23, 30));
            $this->plot(Carbon::create(2036, 12, 31, 23, 59));
            $this->plot(Carbon::create(2037, 2, 15))->forceFill(['archived_at' => now()])->save();

            $this->sale($customer, $soldOnce);
            $this->sale($customer, $soldTwice);
            $this->sale($customer, $soldTwice);
        });

        DB::flushQueryLog();
        DB::enableQueryLog();
        $status = $this->chartData(new NumeraStatus);
        $this->assertCount(1, DB::getQueryLog());

        DB::flushQueryLog();
        $registered = $this->chartData(new NumeraChart);
        $this->assertCount(1, DB::getQueryLog());
        DB::disableQueryLog();

        $sold = $status['datasets'][0]['data'];
        $unsold = $status['datasets'][1]['data'];

        $this->assertSame([0, 2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $sold);
        $this->assertSame([1, 0, 0, 1, 0, 0, 0, 0, 0, 0, 0, 1], $unsold);
        $this->assertSame(array_map(fn (int $a, int $b): int => $a + $b, $sold, $unsold), $registered['datasets'][0]['data']);

        $labels = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $this->assertSame($labels, $status['labels']);
        $this->assertSame($labels, $registered['labels']);
    }

    public function test_the_sold_card_reads_the_stored_pair_and_shows_a_dash_when_missing(): void
    {
        Cache::forever(PlotSidebarCounts::KEY, ['sold' => 7, 'unsold' => 2]);

        $this->assertSame(7, $this->soldCardValue());

        Cache::forget(PlotSidebarCounts::KEY);
        $this->resetCounts();
        $lock = Cache::lock(PlotSidebarCounts::KEY, 30);
        $this->assertTrue($lock->get());

        try {
            $this->assertSame('—', $this->soldCardValue());
        } finally {
            $lock->release();
        }
    }

    public function test_no_widget_refreshes_itself(): void
    {
        foreach ([StatsOverview::class, NumeraStatus::class, NumeraChart::class] as $widget) {
            $this->assertNull((new ReflectionClass($widget))->getProperty('pollingInterval')->getValue(), $widget);
        }
    }

    private function chartData(object $widget): array
    {
        return (function (): array {
            return $this->getData();
        })->call($widget);
    }

    private function soldCardValue(): mixed
    {
        $stats = (function (): array {
            return $this->getStats();
        })->call(new StatsOverview);

        return $stats[4]->getValue();
    }

    private function plot(Carbon $createdAt): Numeraha
    {
        $plot = new Numeraha([
            'numera_id' => 'TEST-'.uniqid(),
            'numera_type' => '5 بسوه ای',
            'Land_Area' => '500',
            'date' => $createdAt->toDateString(),
            'sharwali_tarifa_price' => '25000',
            'north' => 'سړک',
            'south' => 'سړک',
            'east' => 'سړک',
            'west' => 'سړک',
            'description' => 'test',
        ]);
        $plot->created_at = $createdAt;
        $plot->save();

        return $plot;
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

    private function sale(Customers $customer, Numeraha $plot): void
    {
        CustomerNumeraha::create([
            'customer_id' => $customer->id,
            'numeraha_id' => $plot->id,
            'total_price' => '1000',
            'payed_price' => '0',
        ]);
    }

    private function resetCounts(): void
    {
        $class = new ReflectionClass(PlotSidebarCounts::class);

        foreach (['paused' => false, 'memoized' => false, 'memo' => null] as $name => $value) {
            $class->getProperty($name)->setValue(null, $value);
        }
    }
}
