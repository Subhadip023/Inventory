<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A supplier's bill. Never edited or deleted: a wrong one is cancelled. */
class Purchase extends Model
{
    protected $fillable = [
        'shop_id', 'supplier_id', 'created_by', 'bill_no', 'bill_date', 'discount_amount', 'taxable_amount',
        'tax_amount', 'other_amount', 'round_off', 'net_amount', 'note', 'cancelled_at', 'cancelled_by', 'cancel_reason',
    ];

    protected $casts = [
        'bill_date' => 'date:Y-m-d',
        'cancelled_at' => 'datetime',
        'discount_amount' => 'decimal:2',
        'taxable_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'other_amount' => 'decimal:2',
        'round_off' => 'decimal:2',
        'net_amount' => 'decimal:2',
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items()
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function cancelledBy()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function scopeNotCancelled(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('cancelled_at'));
    }
}
