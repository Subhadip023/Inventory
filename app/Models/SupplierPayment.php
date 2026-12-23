<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Money paid to a supplier. */
class SupplierPayment extends Model
{
    use SoftDeletes;

    protected $fillable = ['shop_id', 'supplier_id', 'purchase_id', 'created_by', 'amount', 'mode', 'reference_no', 'paid_on'];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_on' => 'date:Y-m-d',
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }
}
