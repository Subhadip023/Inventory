<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseItem extends Model
{
    protected $fillable = [
        'purchase_id', 'product_id', 'batch_id', 'batch_no', 'expiry_date', 'quantity', 'free_quantity', 'rate', 'mrp',
        'discount', 'gst_rate', 'discount_amount', 'taxable_amount', 'tax_amount', 'total', 'unit_cost',
    ];

    protected $casts = [
        'expiry_date' => 'date:Y-m-d',
        'quantity' => 'integer',
        'free_quantity' => 'integer',
        'rate' => 'decimal:2',
        'mrp' => 'decimal:2',
        'discount' => 'decimal:2',
        'gst_rate' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'taxable_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'unit_cost' => 'decimal:2',
    ];

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function batch()
    {
        return $this->belongsTo(Batch::class);
    }

    /** Units that went into stock. */
    public function units(): int
    {
        return $this->quantity + $this->free_quantity;
    }
}
