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

    protected $casts = [
        'type' => 'integer',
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

    public function isWholesale(): bool
    {
        return (int) $this->type === self::TYPE_WHOLESALE;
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
