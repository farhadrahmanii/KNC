<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stage extends Model
{
    protected $fillable = [
        'number',
    ];

    public function numerahas(): HasMany
    {
        return $this->hasMany(Numeraha::class);
    }

    public function getLabelAttribute(): string
    {
        return 'پړاو '.$this->number;
    }
}
