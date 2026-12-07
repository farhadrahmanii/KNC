<?php

namespace App\Support;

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

        return self::labels(array_keys(self::places()[$province] ?? []));
    }

    /**
     * @return array<string, string>
     */
    public static function villages(?string $province, ?string $district): array
    {
        if ($province === null || $province === '' || $district === null || $district === '') {
            return [];
        }

        return self::labels(self::places()[$province][$district] ?? []);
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
