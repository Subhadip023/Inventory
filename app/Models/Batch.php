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
     * Put units of a sold batch back into stock. Call inside a transaction.
     *
     * @return bool false when the batch no longer exists
     */
    public static function putBack(?int $id, int $quantity): bool
    {
        $batch = $id ? self::withTrashed()->lockForUpdate()->find($id) : null;
        if (!$batch) {
            return false;
        }
        if ($batch->trashed()) {
            // Deleted since the sale. Bring it back holding only what was
            // returned, not the stock it had when it was deleted.
            $batch->restore();
            $batch->update(['quantity' => $quantity]);
        } else {
            $batch->increment('quantity', $quantity);
        }

        return true;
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
     * Price this batch is billed at in the given shop, and where it came from.
     *
     * Retail: selling price, else the shop's own formula if it uses one, else MRP,
     * else the product's price (all GST-inclusive, the formula never above MRP).
     * Wholesale: the selling price is the wholesale rate (GST-exclusive). Without
     * one, the rate is worked out the way the shop chose:
     *  - cost plus markup: purchase price plus the shop's markup, but never above
     *    MRP without GST. A batch with no purchase price falls through to:
     *  - custom formula: the shop's own (see PricingFormula::rateFor), also capped.
     *    A batch it gives no usable rate for falls through too.
     *  - MRP less margin: GST taken out of the MRP, less the shop's margin.
     *
     * @return array{rate: ?float, source: ?string} source is one of
     *         selling_price, mrp, cost_plus_markup, custom_formula, mrp_less_margin, product_price, or null
     */
    public function priceFor(Shop $shop, ?Product $product = null, float $gstRate = 0): array
    {
        if ($this->selling_price !== null && (float) $this->selling_price > 0) {
            return ['rate' => round((float) $this->selling_price, 2), 'source' => 'selling_price'];
        }
        $rate = $shop->activeFormula()?->rateFor((float) $this->mrp, (float) $this->purchase_price, $gstRate, $shop->pricesIncludeTax());
        if ($rate !== null) {
            return ['rate' => $rate, 'source' => 'custom_formula'];
        }

        if (!$shop->isWholesale()) {
            $rate = $this->billingRate($product);
            $source = match (true) {
                $rate === null => null,
                $this->mrp !== null && (float) $this->mrp > 0 => 'mrp',
                default => 'product_price',
            };

            return ['rate' => $rate, 'source' => $source];
        }

        $exGst = (float) $this->mrp > 0 ? (float) $this->mrp * 100 / (100 + $gstRate) : null;
        if ($shop->pricesFromCost() && (float) $this->purchase_price > 0) {
            $rate = (float) $this->purchase_price * (100 + $shop->wholesaleMarkup()) / 100;

            return ['rate' => round($exGst === null ? $rate : min($rate, $exGst), 2), 'source' => 'cost_plus_markup'];
        }
        if ($exGst !== null) {
            return ['rate' => round($exGst * (100 - $shop->wholesaleMargin()) / 100, 2), 'source' => 'mrp_less_margin'];
        }
        $price = ($product ?? $this->product)?->price;
        if ($price !== null && (float) $price > 0) {
            return ['rate' => round((float) $price, 2), 'source' => 'product_price'];
        }

        return ['rate' => null, 'source' => null];
    }

    /**
     * Whether a price loses money in this shop. GST inside a retail price is not
     * the shop's to keep. False when the cost is not known.
     */
    public function isBelowCost(?float $rate, Shop $shop, float $gstRate = 0): bool
    {
        if ($rate === null || $this->purchase_price === null) {
            return false;
        }
        if ($shop->pricesIncludeTax()) {
            $rate = round($rate * 100 / (100 + $shop->chargeableGstRate($gstRate)), 2);
        }

        return $rate < (float) $this->purchase_price;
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
