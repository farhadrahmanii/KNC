<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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
        'parcel_area',
        'building_area',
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
    ];

    protected $casts = [
        'documents' => 'array',
    ];

    public function Customers(): BelongsToMany
    {
        return $this->belongsToMany(Customers::class, 'customer_numerahas', 'numeraha_id', 'customer_id'); // Numeraha belongs to a Customer
    }

    public function sales(): HasMany
    {
        return $this->hasMany(CustomerNumeraha::class, 'numeraha_id');
    }

    /**
     * Stored values carry plot numbers (e.g. "HD26,HD25"), so match on contains, not equals.
     */
    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('numera_type', 'like', "%{$type}%");
    }
    // In App\Models\Numeraha
    // public function numeraha(): BelongsTo
    // {
    //     return $this->belongsTo(CustomerNumeraha::class);
    // }

}
