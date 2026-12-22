<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Shop extends Model
{
    /** @use HasFactory<\Database\Factories\ShopFactory> */
    use HasFactory;

    protected $guarded = [];

    const TYPE_RETAIL = 1;
    const TYPE_WHOLESALE = 2;

    const STATUS_ACTIVE = 'active';
    const STATUS_INACTIVE = 'inactive';

    /** Default margin below MRP (excl. GST) for wholesale batches without a rate. */
    const DEFAULT_WHOLESALE_MARGIN = 20;

    protected $casts = [
        'type' => 'integer',
        'wholesale_margin' => 'decimal:2',
    ];

    protected $appends = [
        'type_name',
    ];

    public static function getTypeOptions(): array
    {
        return [
            self::TYPE_RETAIL => 'Retail',
            self::TYPE_WHOLESALE => 'Wholesale',
        ];
    }

    public function getTypeNameAttribute(): string
    {
        return $this->type === self::TYPE_WHOLESALE ? 'Wholesale' : 'Retail';
    }

    public function isRetail(): bool
    {
        return (int) $this->type === self::TYPE_RETAIL;
    }

    /**
     * Retail shops sell at GST-inclusive prices (MRP-style); wholesale shops
     * quote GST-exclusive rates and add GST on top.
     */
    public function pricesIncludeTax(): bool
    {
        return !$this->isWholesale();
    }

    /** Only a GST-registered shop may charge GST (CGST Act, s. 32). */
    public function isGstRegistered(): bool
    {
        return filled($this->gst_number);
    }

    /** GST rate to charge on a product: its own rate, or 0 if the shop has no GSTIN. */
    public function chargeableGstRate(float $productGstRate): float
    {
        return $this->isGstRegistered() ? $productGstRate : 0.0;
    }

    public function isWholesale(): bool
    {
        return (int) $this->type === self::TYPE_WHOLESALE;
    }

    public function wholesaleMargin(): float
    {
        return (float) ($this->wholesale_margin ?? self::DEFAULT_WHOLESALE_MARGIN);
    }

    public function users()
    {
        return $this->belongsToMany(User::class, 'shop_user')
                    ->using(ShopUser::class)
                    ->withPivot('role')
                    ->withTimestamps();
    }

    public function isActive(): bool
    {
        return $this->status !== self::STATUS_INACTIVE;
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
