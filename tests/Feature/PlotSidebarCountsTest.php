<?php

namespace Tests\Feature;

use App\Imports\MyNumerahaImport;
use App\Models\CustomerNumeraha;
use App\Models\Numeraha;
use App\Support\PlotSidebarCounts;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use Tests\TestCase;

class PlotSidebarCountsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->resetCounts();
        Cache::forget(PlotSidebarCounts::KEY);
    }

    public function test_a_stored_pair_is_read_without_counting_plots(): void
    {
        Cache::forever(PlotSidebarCounts::KEY, ['sold' => 0, 'unsold' => 4]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $pair = PlotSidebarCounts::read();

        $this->assertSame(['sold' => 0, 'unsold' => 4], $pair);
        $this->assertSame([], $this->plotQueries());

        $this->resetCounts();
        DB::flushQueryLog();

        $this->assertSame(['sold' => 0, 'unsold' => 4], PlotSidebarCounts::read());
        $this->assertSame([], $this->plotQueries());

        $sold = $this->sidebarItem('د پلورل شویو نمرو لیست');
        $unsold = $this->sidebarItem('د پاتی نمرو لیست');

        $this->assertSame('0', $sold->getBadge());
        $this->assertSame('4', $unsold->getBadge());
    }

    public function test_a_missing_or_broken_pair_is_built_once(): void
    {
        Cache::forever(PlotSidebarCounts::KEY, ['sold' => 'nope']);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $pair = PlotSidebarCounts::read();
        $again = PlotSidebarCounts::read();

        $this->assertSame($pair, $again);
        $this->assertIsInt($pair['sold']);
        $this->assertIsInt($pair['unsold']);
        $this->assertCount(2, $this->plotQueries());
        $this->assertSame($pair, Cache::get(PlotSidebarCounts::KEY));
    }

    public function test_plot_and_sale_changes_refresh_once_and_a_plain_edit_does_not(): void
    {
        Cache::forever(PlotSidebarCounts::KEY, ['sold' => 3, 'unsold' => 8]);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $plain = new Numeraha;
        app('events')->dispatch('eloquent.saved: '.Numeraha::class, $plain);

        $this->assertSame(['sold' => 3, 'unsold' => 8], Cache::get(PlotSidebarCounts::KEY));
        $this->assertSame([], $this->plotQueries());

        PlotSidebarCounts::withoutRefresh(function (): void {
            $created = new Numeraha;
            $created->wasRecentlyCreated = true;
            app('events')->dispatch('eloquent.saved: '.Numeraha::class, $created);
        });

        $this->assertSame(['sold' => 3, 'unsold' => 8], Cache::get(PlotSidebarCounts::KEY));
        $this->assertSame([], $this->plotQueries());

        $created = new Numeraha;
        $created->wasRecentlyCreated = true;
        app('events')->dispatch('eloquent.saved: '.Numeraha::class, $created);
        $this->assertNotSame(['sold' => 3, 'unsold' => 8], Cache::get(PlotSidebarCounts::KEY));

        Cache::forever(PlotSidebarCounts::KEY, ['sold' => 3, 'unsold' => 8]);
        $this->resetCounts();
        app('events')->dispatch('eloquent.archived: '.Numeraha::class, new Numeraha);
        $this->assertNotSame(['sold' => 3, 'unsold' => 8], Cache::get(PlotSidebarCounts::KEY));

        Cache::forever(PlotSidebarCounts::KEY, ['sold' => 3, 'unsold' => 8]);
        $this->resetCounts();
        app('events')->dispatch('eloquent.unArchived: '.Numeraha::class, new Numeraha);
        $this->assertNotSame(['sold' => 3, 'unsold' => 8], Cache::get(PlotSidebarCounts::KEY));

        Cache::forever(PlotSidebarCounts::KEY, ['sold' => 3, 'unsold' => 8]);
        $this->resetCounts();
        app('events')->dispatch('eloquent.deleted: '.Numeraha::class, new Numeraha);
        $this->assertNotSame(['sold' => 3, 'unsold' => 8], Cache::get(PlotSidebarCounts::KEY));

        Cache::forever(PlotSidebarCounts::KEY, ['sold' => 3, 'unsold' => 8]);
        $this->resetCounts();
        app('events')->dispatch('eloquent.saved: '.CustomerNumeraha::class, new CustomerNumeraha);
        $this->assertNotSame(['sold' => 3, 'unsold' => 8], Cache::get(PlotSidebarCounts::KEY));

        Cache::forever(PlotSidebarCounts::KEY, ['sold' => 3, 'unsold' => 8]);
        $this->resetCounts();
        app('events')->dispatch('eloquent.deleted: '.CustomerNumeraha::class, new CustomerNumeraha);
        $this->assertNotSame(['sold' => 3, 'unsold' => 8], Cache::get(PlotSidebarCounts::KEY));
    }

    public function test_an_import_refreshes_once_after_the_sheet_call(): void
    {
        Cache::forever(PlotSidebarCounts::KEY, ['sold' => 3, 'unsold' => 8]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        (new MyNumerahaImport)->collection(collect());

        $this->assertCount(2, $this->plotQueries());
        $this->assertIsInt(Cache::get(PlotSidebarCounts::KEY)['sold']);
    }

    public function test_a_missed_lock_keeps_the_older_pair_and_a_missing_pair_stays_blank(): void
    {
        Cache::forever(PlotSidebarCounts::KEY, ['sold' => 4, 'unsold' => 9]);
        $lock = Cache::lock(PlotSidebarCounts::KEY, 30);
        $this->assertTrue($lock->get());

        try {
            $this->assertNull(PlotSidebarCounts::rebuild());
        } finally {
            $lock->release();
        }

        $this->assertSame(['sold' => 4, 'unsold' => 9], Cache::get(PlotSidebarCounts::KEY));

        Cache::forget(PlotSidebarCounts::KEY);
        $this->resetCounts();
        $lock = Cache::lock(PlotSidebarCounts::KEY, 30);
        $this->assertTrue($lock->get());

        try {
            $this->assertNull(PlotSidebarCounts::read());
            $this->assertNull(PlotSidebarCounts::read());
        } finally {
            $lock->release();
        }

        $this->assertNull(Cache::get(PlotSidebarCounts::KEY));

        $this->assertNull($this->sidebarItem('د پلورل شویو نمرو لیست')->getBadge());
    }

    private function sidebarItem(string $label): mixed
    {
        $item = collect(Filament::getPanel('admin')->getNavigationItems())
            ->first(fn ($item): bool => $item->getLabel() === $label);

        $this->assertNotNull($item);

        return $item;
    }

    /**
     * @return list<string>
     */
    private function plotQueries(): array
    {
        return array_values(array_filter(
            array_map(fn (array $query): string => $query['query'], DB::getQueryLog()),
            fn (string $sql): bool => str_contains(strtolower($sql), 'numerahas'),
        ));
    }

    private function resetCounts(): void
    {
        $class = new ReflectionClass(PlotSidebarCounts::class);

        foreach (['paused' => false, 'memoized' => false, 'memo' => null] as $name => $value) {
            $property = $class->getProperty($name);
            $property->setValue(null, $value);
        }
    }
}
