<?php

namespace App\Models;

use App\Support\FinancialYear;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'shop_id',
        'customer_id',
        'place_of_supply',
        'is_interstate',
        'seller_gstin',
        'bill_note',
        'customer_request_id',
        'created_by',
        'credit_override_by',
        'below_cost_approved_by',
        'grand_total',
        'discount',
        'prices_include_tax',
        'discount_amount',
        'taxable_amount',
        'tax_amount',
        'round_off',
        'net_amount',
        'returned_amount',
        'paid_amount',
        'advance_used',
        'previous_dues',
        'payment_status',
        'status',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'refund_amount',
        'refund_mode',
    ];

    protected $casts = [
        'grand_total' => 'decimal:2',
        'discount' => 'decimal:2',
        'prices_include_tax' => 'boolean',
        'is_interstate' => 'boolean',
        'discount_amount' => 'decimal:2',
        'taxable_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'round_off' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'returned_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'advance_used' => 'decimal:2',
        'previous_dues' => 'array',
        'bill_seq' => 'integer',
        'cancelled_at' => 'datetime',
        'refund_amount' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            if ($order->bill_no === null && $order->shop_id) {
                [$order->bill_no, $order->bill_seq] = self::nextNumber((int) $order->shop_id, $order->created_at ?? now());
            }
        });
    }

    /**
     * The shop's next bill number, e.g. INV/26-27/0001. The count
     * goes on when the shop changes its prefix. Must run in the same
     * transaction as the bill: then two bills at once wait for each other, and a
     * bill that fails to save gives its number back.
     *
     * @return array{0: string, 1: int}
     */
    private static function nextNumber(int $shopId, CarbonInterface $at): array
    {
        $series = ['shop_id' => $shopId, 'year' => FinancialYear::label($at)];
        DB::table('bill_counters')->upsert([$series + ['last_number' => 1]], ['shop_id', 'year'], ['last_number' => DB::raw('bill_counters.last_number + 1')]);
        $number = (int) DB::table('bill_counters')->where($series)->value('last_number');

        $prefix = Shop::findOrFail($shopId, ['id', 'bill_prefix'])->billPrefix();

        return [sprintf('%s/%s/%04d', $prefix, $series['year'], $number), $number];
    }

    public function shop()
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /** The phone order this bill supplies, if any. */
    public function customerRequest()
    {
        return $this->belongsTo(CustomerRequest::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function creditOverrideBy()
    {
        return $this->belongsTo(User::class, 'credit_override_by');
    }

    public function belowCostApprovedBy()
    {
        return $this->belongsTo(User::class, 'below_cost_approved_by');
    }

    public function cancelledBy()
    {
        return $this->belongsTo(User::class, 'cancelled_by')->withTrashed();
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /** Bills that count towards sales, profit and what customers owe. */
    public function scopeNotCancelled($query)
    {
        return $query->whereNull($this->qualifyColumn('cancelled_at'));
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function returns()
    {
        return $this->hasMany(OrderReturn::class)->orderBy('id');
    }

    /** What the customer still has to pay on this bill. */
    public function due(): float
    {
        return $this->isCancelled() ? 0.0 : max(0.0, round((float) $this->net_amount - (float) $this->returned_amount - (float) $this->paid_amount, 2));
    }

    public function payments()
    {
        return $this->hasMany(Payment::class, 'order_id');
    }

    public function ledgerEntries()
    {
        return $this->hasMany(CustomerLedger::class, 'order_id');
    }

    public function addProducts(array $products)
    {
        return $this->orderItems()->createMany($products);
    }

    /**
     * Recalculates paid_amount and payment_status derived from associated payments
     * and any part settled from the customer's advance, less money given back
     * (or moved to their account) for returned items.
     */
    public function recalculatePaymentStatus(): void
    {
        $paidSum = round((float) $this->payments()->sum('amount') + (float) $this->advance_used
            - (float) $this->returns()->sum('refund_amount') - (float) $this->returns()->sum('kept_amount'), 2);
        $targetTotal = (float) $this->net_amount > 0 ? (float) $this->net_amount : (float) $this->grand_total;

        $returned = (float) $this->returned_amount;
        $targetTotal = round($targetTotal - $returned, 2);

        $status = 'unpaid';
        if ($paidSum >= $targetTotal && ($targetTotal > 0 || $returned > 0)) {
            $status = 'paid';
        } elseif ($paidSum > 0) {
            $status = 'partial';
        }

        $this->update([
            'paid_amount' => $paidSum,
            'payment_status' => $status,
        ]);
    }
}
