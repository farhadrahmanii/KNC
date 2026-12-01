<?php

namespace App\Imports;

use App\Models\Numeraha;
use App\Support\PlotSidebarCounts;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;

class MyNumerahaImport implements ToCollection
{
    public function collection(Collection $collection): void
    {
        try {
            PlotSidebarCounts::withoutRefresh(function () use ($collection): void {
                foreach ($collection as $row) {
                    Numeraha::create([
                        'Land_Area' => $row[0],
                        'numera_id' => $row[1],
                        'date' => $row[2],
                        'numera_type' => $row[3],
                    ]);
                }
            });
        } finally {
            // The sheet import already sits in a database transaction, so count after it commits.
            DB::afterCommit(static function (): void {
                PlotSidebarCounts::rebuild();
            });
        }
    }
}
