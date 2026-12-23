<?php

namespace App\Models;

use App\Support\Unit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Product extends Model
{
    /** @use HasFactory<\Database\Factories\ProductFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'universal_product_id',
        'shop_id',
        'sku',
        'unit',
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

    /** What one of it is: the shop's choice, else the usual one for its category. */
    public function unitName(): string
    {
        return $this->unit ?: Unit::forCategory($this->universalProduct?->medicineCategory?->name);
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

    /**
     * The shop's product for this catalogue item: the existing one, a removed one
     * brought back, or a new one. Used when stock arrives for a medicine the shop
     * hasn't carried before. $price is the fallback billing price for new products.
     */
    public static function forShop(int $shopId, UniversalProduct $item, float $price = 0): self
    {
        $product = static::withTrashed()
            ->where('shop_id', $shopId)
            ->where('universal_product_id', $item->id)
            ->orderByRaw('deleted_at IS NULL DESC')
            ->first();

        if ($product) {
            if ($product->trashed()) {
                $product->restore();
            }

            return $product;
        }

        return static::create([
            'shop_id' => $shopId,
            'universal_product_id' => $item->id,
            'sku' => static::uniqueSku($shopId, $item->name),
            'price' => $price,
        ]);
    }

    /** "Dolo 650" => "dolo-650", or "dolo-650-2" if the shop already uses it. */
    public static function uniqueSku(int $shopId, string $name): string
    {
        $base = Str::slug($name) ?: 'product';
        $taken = static::where('shop_id', $shopId)->where('sku', 'like', $base.'%')->pluck('sku')->flip();
        $sku = $base;
        for ($n = 2; isset($taken[$sku]); $n++) {
            $sku = $base.'-'.$n;
        }

        return $sku;
    }
}
