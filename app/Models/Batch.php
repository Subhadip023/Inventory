<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Batch extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'shop_id',
        'product_id',
        'batch_no',
        'expiry_date',
        'quantity',
        'purchase_price',
        'mrp',
        'selling_price',
    ];

    protected $casts = [
        'expiry_date'    => 'date',
        'quantity'       => 'integer',
        'purchase_price' => 'decimal:2',
        'mrp'            => 'decimal:2',
        'selling_price'  => 'decimal:2',
    ];

    public function shop()
    {
        return $this->belongsTo(Shop::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Price this batch is billed at: its selling price, else its MRP, else the
     * product's price. Null when none is set.
     */
    public function billingRate(?Product $product = null): ?float
    {
        foreach ([$this->selling_price, $this->mrp, ($product ?? $this->product)?->price] as $price) {
            if ($price !== null && (float) $price > 0) {
                return round((float) $price, 2);
            }
        }

        return null;
    }

    /**
     * Expiry buckets used by alerts, the dashboard and the expiry report.
     * key => [from days, to days] relative to today (inclusive); null = open.
     */
    public const EXPIRY_BUCKETS = [
        'expired' => [null, -1],
        '30' => [0, 30],
        '60' => [31, 60],
        '90' => [61, 90],
    ];

    /** Today's date in the shop's timezone (not the UTC app clock). */
    public static function today(): Carbon
    {
        return Carbon::now(config('app.business_timezone', 'Asia/Kolkata'))->startOfDay();
    }

    public function scopeInStock(Builder $query): Builder
    {
        return $query->where('quantity', '>', 0);
    }

    /** Sellable: no expiry date, or expiring today or later. */
    public function scopeNotExpired(Builder $query): Builder
    {
        return $query->where(function ($q) {
            $q->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', static::today()->toDateString());
        });
    }

    /** Batches whose expiry falls in one of EXPIRY_BUCKETS. */
    public function scopeInExpiryBucket(Builder $query, string $bucket): Builder
    {
        [$from, $to] = static::EXPIRY_BUCKETS[$bucket];
        $today = static::today();

        $query->whereNotNull('expiry_date');
        if ($from !== null) {
            $query->whereDate('expiry_date', '>=', $today->copy()->addDays($from)->toDateString());
        }
        if ($to !== null) {
            $query->whereDate('expiry_date', '<=', $today->copy()->addDays($to)->toDateString());
        }

        return $query;
    }

    /** Expired or expiring within the first alert window (30 days). */
    public function scopeNeedsExpiryAttention(Builder $query): Builder
    {
        return $query->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', static::today()->addDays(static::EXPIRY_BUCKETS['30'][1])->toDateString());
    }

    /** Days until expiry (negative once expired), or null without a date. */
    public function daysToExpiry(): ?int
    {
        if (!$this->expiry_date) {
            return null;
        }

        return (int) static::today()->diffInDays(Carbon::parse($this->expiry_date->toDateString(), config('app.business_timezone', 'Asia/Kolkata')), false);
    }
}
