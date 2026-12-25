<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Items brought back from one bill, all at once. Made by OrderReturnService. */
class OrderReturn extends Model
{
    protected $fillable = [
        'shop_id', 'order_id', 'created_by', 'number', 'reason', 'grand_total', 'discount_amount',
        'taxable_amount', 'tax_amount', 'round_off', 'net_amount', 'refund_amount', 'refund_mode', 'kept_amount',
    ];

    protected static function booted(): void
    {
        static::creating(function (OrderReturn $return) {
            $prefix = $return->shop->billPrefix();
            $return->prefix = $prefix === Shop::DEFAULT_BILL_PREFIX ? null : $prefix;
        });
    }

    protected $casts = [
        'grand_total' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'taxable_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'round_off' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'refund_amount' => 'decimal:2',
        'kept_amount' => 'decimal:2',
    ];

    protected $appends = ['label'];

    /** As printed, e.g. RET-000012, or WHS-RET-000012 in a shop with its own bill prefix. */
    public function getLabelAttribute(): string
    {
        return ($this->prefix ? $this->prefix.'-' : '').'RET-'.str_pad((string) $this->number, 6, '0', STR_PAD_LEFT);
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function items()
    {
        return $this->hasMany(OrderReturnItem::class);
    }
}
