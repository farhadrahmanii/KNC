<?php

namespace App\Support;

use App\Models\ExtraPlace;

class AfghanistanPlaces
{
    /** @var array<string, array<string, list<string>>>|null */
    private static ?array $places = null;

    /**
     * @return array<string, string>
     */
    public static function provinces(): array
    {
        return self::labels(array_keys(self::places()));
    }

    /**
     * @return array<string, string>
     */
    public static function districts(?string $province): array
    {
        if ($province === null || $province === '') {
            return [];
        }

        $names = array_keys(self::places()[$province] ?? []);
        $extras = ExtraPlace::query()
            ->where('kind', ExtraPlace::KIND_DISTRICT)
            ->where('province', $province)
            ->orderBy('name')
            ->pluck('name')
            ->all();

        return self::labels(self::mergeNames($names, $extras));
    }

    /**
     * @return array<string, string>
     */
    public static function villages(?string $province, ?string $district): array
    {
        if ($province === null || $province === '' || $district === null || $district === '') {
            return [];
        }

        $names = self::places()[$province][$district] ?? [];
        $extras = ExtraPlace::query()
            ->where('kind', ExtraPlace::KIND_VILLAGE)
            ->where('province', $province)
            ->where('district', $district)
            ->orderBy('name')
            ->pluck('name')
            ->all();

        return self::labels(self::mergeNames($names, $extras));
    }

    /**
     * @param  list<string>  $names
     * @return array<string, string>
     */
    private static function labels(array $names): array
    {
        return $names === [] ? [] : array_combine($names, $names);
    }

    /**
     * @param  list<string>  $base
     * @param  list<string>  $extras
     * @return list<string>
     */
    private static function mergeNames(array $base, array $extras): array
    {
        foreach ($extras as $name) {
            if (! in_array($name, $base, true)) {
                $base[] = $name;
            }
        }

        return $base;
    }

    /**
     * @return array<string, array<string, list<string>>>
     */
    private static function places(): array
    {
        if (self::$places === null) {
            self::$places = json_decode(file_get_contents(dirname(__DIR__, 2).'/database/data/afghanistan-places.json'), true);
        }

        return self::$places;
    }
}
