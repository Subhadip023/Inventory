<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
   protected $fillable = [
       'order_id', 'product_id', 'batch_id', 'quantity', 'unit', 'price', 'cost_price',
       'mrp', 'gst_rate', 'discount_amount', 'taxable_amount', 'tax_amount', 'total',
   ];

   /** Cashiers see bills but not costs: profit goes out through BillProfitService. */
   protected $hidden = ['cost_price'];

   protected $casts = [
       'cost_price' => 'decimal:2',
       'price' => 'decimal:2',
       'mrp' => 'decimal:2',
       'gst_rate' => 'decimal:2',
       'discount_amount' => 'decimal:2',
       'taxable_amount' => 'decimal:2',
       'tax_amount' => 'decimal:2',
       'total' => 'decimal:2',
   ];


   public function order()
   {
       return $this->belongsTo(Order::class);
   }

   public function product()
   {
       return $this->belongsTo(Product::class);
   }

   public function batch()
   {
       // Batches are soft-deleted; an old bill must still show its batch.
       return $this->belongsTo(Batch::class)->withTrashed();
   }

   public function returnItems()
   {
       return $this->hasMany(OrderReturnItem::class);
   }

   public function addProducts($products)

   {

       return $this->createMany($products);    
   }

   public function addProduct(int $productId, int $quantity, float $price)
   {
        return $this->orderItems()->create([
            'product_id' => $productId,
            'quantity'   => $quantity,
            'price'      => $price,
        ]);
   }


}
