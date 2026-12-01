<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    /** @use HasFactory<\Database\Factories\ProductFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'universal_product_id',
        'shop_id',
        'sku',
        'price',
        'min_stock_alert',
        'is_active',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    protected $appends = ['quantity'];

    public function universalProduct()
    {
        return $this->belongsTo(UniversalProduct::class, 'universal_product_id');
    }

    public function universal_product()
    {
        return $this->universalProduct();
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class);
    }

    public function batches()
    {
        return $this->hasMany(Batch::class);
    }

    /**
     * Stock on hand, summed across all batches. Uses the loaded relation when
     * available to avoid an extra query per product in listings.
     */
    public function getQuantityAttribute(): int
    {
        if ($this->relationLoaded('batches')) {
            return (int) $this->batches->sum('quantity');
        }

        return (int) $this->batches()->sum('quantity');
    }

    public function getTotalQuantityAttribute(): int
    {
        return $this->quantity;
    }
}
