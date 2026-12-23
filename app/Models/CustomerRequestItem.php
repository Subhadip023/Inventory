<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerRequestItem extends Model
{
    protected $fillable = ['customer_request_id', 'universal_product_id', 'name', 'quantity', 'supplied_quantity', 'promised_price'];

    protected $casts = ['quantity' => 'integer', 'supplied_quantity' => 'integer', 'promised_price' => 'decimal:2'];

    protected $appends = ['left'];

    public function request()
    {
        return $this->belongsTo(CustomerRequest::class, 'customer_request_id');
    }

    public function universalProduct()
    {
        return $this->belongsTo(UniversalProduct::class);
    }

    /** Units the customer is still waiting for. */
    public function getLeftAttribute(): int
    {
        return max(0, $this->quantity - $this->supplied_quantity);
    }
}
