<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Customers extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'father_name',
        'grand_father_name',
        'province',
        'district',
        'village',
        'tazkira',
        'mobile_number',
        'Customer_image',
        'job',
        'responsable_name',
        'responsable_father_name',
        'responsable_grand_father_name',
        'responsable_province',
        'responsable_district',
        'responsable_village',
        'responsable_tazkira',
        'responsable_mobile_number',
        'responsable_image',
        'responsable_job',
    ];

    protected static function booted(): void
    {
        // The code is printed on sale documents, so it is set once and never follows later tazkira edits.
        static::created(function (Customers $customer): void {
            if ($customer->customer_code === null) {
                $customer->customer_code = static::codeFor($customer->id, $customer->tazkira);
                $customer->saveQuietly();
            }
        });

        // The database drops the fingerprint rows itself. The encrypted pictures are files, so they go here.
        static::deleting(function (Customers $customer): void {
            Storage::disk('local')->deleteDirectory(CustomerFingerprint::folderFor($customer->id));
        });
    }

    /**
     * C-{id, at least 2 digits}-{last 5 tazkira digits}, e.g. C-07-12345.
     */
    public static function codeFor(int $id, ?string $tazkira): string
    {
        $digits = static::digits($tazkira);

        return 'C-'.str_pad((string) $id, 2, '0', STR_PAD_LEFT).'-'.str_pad(substr($digits, -5), 5, '0', STR_PAD_LEFT);
    }

    /**
     * Only the digits of a typed number, with Arabic and Persian digits turned into Latin ones.
     */
    public static function digits(?string $value): string
    {
        return preg_replace('/\D/', '', strtr((string) $value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]));
    }

    public function numerahas(): BelongsToMany
    {
        return $this->belongsToMany(Numeraha::class, 'customer_numerahas', 'customer_id', 'numeraha_id');
    }

    public function fingerprints(): HasMany
    {
        return $this->hasMany(CustomerFingerprint::class, 'customer_id');
    }

    /**
     * Customers who still owe money, counting every sale they have. The limits apply to the whole debt.
     */
    public function scopeInDebt(Builder $query, ?float $min = null, ?float $max = null): void
    {
        // Subtract before comparing: some databases store these amounts as text.
        $debt = CustomerNumeraha::query()
            ->selectRaw('sum(total_price - payed_price)')
            ->whereColumn('customer_numerahas.customer_id', 'customers.id')
            ->whereRaw('total_price - payed_price > 0');

        $query->where($debt, '>', 0)
            ->when($min !== null, fn (Builder $query) => $query->where($debt, '>=', $min))
            ->when($max !== null, fn (Builder $query) => $query->where($debt, '<=', $max));
    }
}
