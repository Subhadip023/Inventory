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
        'manufacturer_id',
        'hsn_code',
        'gst_rate',
        'drug_schedule',
        'medicine_category_id',
        'verified',
        'shop_id',
        'is_active',
    ];

    protected $attributes = ['is_active' => true];

    /** Which shop added a product is for the super admin only. */
    protected $hidden = ['shop_id'];

    protected $casts = [
        'verified' => 'boolean',
        'is_active' => 'boolean',
        'gst_rate' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        // manufacturer_id is the real link; the manufacturer column keeps a copy of
        // the name for the screens that show it. Setting either fills the other, so
        // forms, the seeder and code that only knows a name all stay in step.
        static::saving(function (UniversalProduct $p) {
            if ($p->isDirty('manufacturer_id')) {
                $p->manufacturer = $p->manufacturer_id ? Manufacturer::find($p->manufacturer_id)?->name : null;
            } elseif ($p->isDirty('manufacturer')) {
                $m = Manufacturer::resolve($p->manufacturer);
                $p->manufacturer_id = $m?->id;
                $p->manufacturer = $m?->name;
            }
        });
    }

    /** What a shop can choose from: the catalogue, and products of its own. */
    public function scopeAvailableTo($query, int $shopId)
    {
        return $query->where(fn ($q) => $q->where('is_active', true)->orWhere('shop_id', $shopId));
    }

    public function isPrivateTo(int $shopId): bool
    {
        return ! $this->is_active && (int) $this->shop_id === $shopId;
    }

    /** The shop whose owner added it. */
    public function shop()
    {
        return $this->belongsTo(Shop::class);
    }

    public function manufacturerRef()
    {
        return $this->belongsTo(Manufacturer::class, 'manufacturer_id');
    }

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
