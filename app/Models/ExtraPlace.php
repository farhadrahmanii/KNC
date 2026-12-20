<?php

namespace App\Models;

use App\Support\AfghanistanPlaces;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class ExtraPlace extends Model
{
    public const KIND_DISTRICT = 'district';

    public const KIND_VILLAGE = 'village';

    protected $fillable = [
        'kind',
        'province',
        'district',
        'name',
    ];

    public static function addDistrict(string $province, string $name): self
    {
        $province = trim($province);
        $name = trim($name);

        self::guardName($name);
        self::guardProvince($province);

        if (array_key_exists($name, AfghanistanPlaces::districts($province))) {
            throw ValidationException::withMessages([
                'name' => 'دا ولسوالی دمخه شته.',
            ]);
        }

        return self::store(self::KIND_DISTRICT, $province, '', $name, 'دا ولسوالی دمخه شته.');
    }

    public static function addVillage(string $province, string $district, string $name): self
    {
        $province = trim($province);
        $district = trim($district);
        $name = trim($name);

        self::guardName($name);
        self::guardProvince($province);

        if ($district === '' || ! array_key_exists($district, AfghanistanPlaces::districts($province))) {
            throw ValidationException::withMessages([
                'district' => 'ولسوالی انتخاب کړی.',
            ]);
        }

        if (array_key_exists($name, AfghanistanPlaces::villages($province, $district))) {
            throw ValidationException::withMessages([
                'name' => 'دا کلی دمخه شته.',
            ]);
        }

        return self::store(self::KIND_VILLAGE, $province, $district, $name, 'دا کلی دمخه شته.');
    }

    private static function guardName(string $name): void
    {
        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => 'نوم ولیکئ.',
            ]);
        }

        if (mb_strlen($name) > 191) {
            throw ValidationException::withMessages([
                'name' => 'نوم باید تر ۱۹۱ تورو زیات نه وي.',
            ]);
        }
    }

    private static function guardProvince(string $province): void
    {
        if ($province === '' || ! array_key_exists($province, AfghanistanPlaces::provinces())) {
            throw ValidationException::withMessages([
                'province' => 'ولایت انتخاب کړی.',
            ]);
        }
    }

    private static function store(string $kind, string $province, string $district, string $name, string $duplicateMessage): self
    {
        try {
            return self::query()->create([
                'kind' => $kind,
                'province' => $province,
                'district' => $district,
                'name' => $name,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'name' => $duplicateMessage,
            ]);
        }
    }
}
