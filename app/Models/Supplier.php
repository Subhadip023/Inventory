<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A company or stockist the shop buys from. */
class Supplier extends Model
{
    protected $fillable = ['shop_id', 'name', 'phone', 'address', 'gst_number', 'dl_number'];

    public function shop()
    {
        return $this->belongsTo(Shop::class);
    }

    public function purchases()
    {
        return $this->hasMany(Purchase::class);
    }

    public function payments()
    {
        return $this->hasMany(SupplierPayment::class);
    }

    /** One with bills or payments must be kept: its history would be lost. */
    public function isUsed(): bool
    {
        return $this->purchases()->exists() || $this->payments()->withTrashed()->exists();
    }
}
