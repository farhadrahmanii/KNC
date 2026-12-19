<?php

namespace App\Imports;

use App\Models\Numeraha;
use App\Support\PlotSidebarCounts;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;

class MyNumerahaImport implements ToCollection
{
    public function collection(Collection $collection): void
    {
        // Skip header row
        $rows = $collection->skip(1);

        try {
            PlotSidebarCounts::withoutRefresh(function () use ($rows): void {
                foreach ($rows as $row) {
                    // Check if row is empty
                    if (empty($row[0])) {
                        continue;
                    }

                    Numeraha::create([
                        'numera_id' => 'GM-'.substr((string) Str::uuid(), 0, 8),
                        'Land_Area' => $row[0] ?? null,
                        'parcel_area' => $row[1] ?? null,
                        'building_area' => $row[2] ?? null,
                        'north' => $row[3] ?? null,
                        'south' => $row[4] ?? null,
                        'east' => $row[5] ?? null,
                        'west' => $row[6] ?? null,
                        'numera_type' => $row[7] ?? '10 بسوه ای',
                        'date' => $row[8] ?? now()->toDateString(),
                        'description' => $row[9] ?? null,
                    ]);
                }
            });
        } finally {
            DB::afterCommit(static function (): void {
                PlotSidebarCounts::rebuild();
            });
        }
    }
}
