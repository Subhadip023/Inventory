<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UniversalProduct extends Model
{
    use HasFactory;

    protected $table = 'universal_products';

    protected $fillable = [
        'name',
        'slug',
        'description',
        'salt_composition',
        'manufacturer',
        'hsn_code',
        'gst_rate',
        'drug_schedule',
        'medicine_category_id',
        'verified',
    ];

    protected $casts = [
        'verified' => 'boolean',
        'gst_rate' => 'decimal:2',
    ];

    /**
     * slug is unique, but two products can share a name (different manufacturers):
     * build it from name + manufacturer and add -2, -3... if still taken.
     */
    public static function uniqueSlug(string $name, ?string $manufacturer = null, ?int $ignoreId = null): string
    {
        $base = \Illuminate\Support\Str::slug(trim($name.' '.$manufacturer)) ?: 'product';
        $slug = $base;
        $n = 2;
        while (static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }

    public function medicineCategory()
    {
        return $this->belongsTo(MedicineCategory::class, 'medicine_category_id');
    }

    /**
     * Alias for category relationship.
     */
    public function category()
    {
        return $this->medicineCategory();
    }
}
