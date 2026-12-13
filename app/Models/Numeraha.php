<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LaravelArchivable\Archivable;

class Numeraha extends Model
{
    use Archivable;

    // protected $primaryKey = 'numerahaID';
    use HasFactory;

    protected $fillable = [
        'numera_id',
        'Land_Area',
        'date',
        // 'tarifa_no',
        // 'numera_price',
        'sharwali_tarifa_price',
        'documents',
        'north',
        'south',
        'east',
        'west',
        'description',
        // 'customer_id',
        'numera_type',
        'stage_id',
        'plot_type',
    ];

    protected $casts = [
        'documents' => 'array',
    ];

    /** Plot sizes, stored in `numera_type`. */
    public const SIZES = [
        '10 بسوه ای' => '10 بسوه ای',
        '9 بسوه ای' => '9 بسوه ای',
        '8 بسوه ای' => '8 بسوه ای',
        '7 بسوه ای' => '7 بسوه ای',
        '6 بسوه ای' => '6 بسوه ای',
        '5 بسوه ای' => '5 بسوه ای',
        '4 بسوه ای' => '4 بسوه ای',
        '3 بسوه ای' => '3 بسوه ای',
        '2.5 بسوه ای' => '2.5 بسوه ای',
        'بلندـمنزل' => 'بلند منزل',
    ];

    /** Plot types, stored by code in `plot_type`. */
    public const PLOT_TYPES = [
        'HD' => 'لوړ تراکم',
        'MD' => 'منځنی تراکم',
        'LD' => 'ټیټ تراکم',
        'MUR' => 'ګډ استوګنځی',
        'CC' => 'مرکزي سوداګریز',
        'SCH' => 'ښوونځي',
        'HC' => 'کلینیکونه او روغتونونه',
        'LC' => 'محلي سوداګریز',
    ];

    /**
     * @return array<string, string>
     */
    public static function plotTypeOptions(): array
    {
        return collect(self::PLOT_TYPES)->map(fn (string $label, string $code): string => $code.' · '.$label)->all();
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    public function Customers(): BelongsToMany
    {
        return $this->belongsToMany(Customers::class, 'customer_numerahas', 'numeraha_id', 'customer_id'); // Numeraha belongs to a Customer
    }

    public function sales(): HasMany
    {
        return $this->hasMany(CustomerNumeraha::class, 'numeraha_id');
    }
    // In App\Models\Numeraha
    // public function numeraha(): BelongsTo
    // {
    //     return $this->belongsTo(CustomerNumeraha::class);
    // }

}
