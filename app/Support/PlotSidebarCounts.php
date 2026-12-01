<?php

namespace App\Support;

use App\Models\Numeraha;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class PlotSidebarCounts
{
    public const KEY = 'sidebar.plot_counts';

    private static bool $paused = false;

    private static bool $memoized = false;

    private static ?array $memo = null;

    /**
     * @return array{sold: int, unsold: int}|null
     */
    public static function read(): ?array
    {
        if (self::$memoized) {
            return self::$memo;
        }

        $pair = self::stored();

        if ($pair === null) {
            $pair = self::rebuild(true);
        }

        self::$memoized = true;
        self::$memo = $pair;

        return $pair;
    }

    /**
     * Recount both numbers and store them together.
     * A fill that finds a pair already stored does not count again.
     *
     * @return array{sold: int, unsold: int}|null
     */
    public static function rebuild(bool $fillOnly = false): ?array
    {
        if (self::$paused) {
            return null;
        }

        $lock = null;

        try {
            $lock = Cache::lock(self::KEY, 30);
            $lock->block(5);

            if ($fillOnly) {
                $existing = self::stored();

                if ($existing !== null) {
                    self::remember($existing);

                    return $existing;
                }
            }

            $counts = DB::transaction(function (): array {
                return [
                    'sold' => Numeraha::query()->whereHas('customers')->count(),
                    'unsold' => Numeraha::query()->whereDoesntHave('customers')->count(),
                ];
            });

            // shortcut: the database cache keeps "forever" for about ten years, then the next page rebuilds.
            if (Cache::forever(self::KEY, $counts) === false) {
                return null;
            }

            self::remember($counts);

            return $counts;
        } catch (Throwable) {
            return null;
        } finally {
            $lock?->release();
        }
    }

    public static function withoutRefresh(callable $work): mixed
    {
        $wasPaused = self::$paused;
        self::$paused = true;

        try {
            return $work();
        } finally {
            self::$paused = $wasPaused;
        }
    }

    public static function isPaused(): bool
    {
        return self::$paused;
    }

    /**
     * @return array{sold: int, unsold: int}|null
     */
    private static function stored(): ?array
    {
        try {
            $value = Cache::get(self::KEY);
        } catch (Throwable) {
            return null;
        }

        if (
            ! is_array($value)
            || ! is_int($value['sold'] ?? null)
            || ! is_int($value['unsold'] ?? null)
            || $value['sold'] < 0
            || $value['unsold'] < 0
        ) {
            return null;
        }

        return [
            'sold' => $value['sold'],
            'unsold' => $value['unsold'],
        ];
    }

    /**
     * @param  array{sold: int, unsold: int}  $pair
     */
    private static function remember(array $pair): void
    {
        self::$memoized = true;
        self::$memo = $pair;
    }
}
