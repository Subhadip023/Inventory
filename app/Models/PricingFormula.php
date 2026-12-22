<?php

namespace App\Models;

use App\Support\Pricing\Formula;
use App\Support\Pricing\FormulaException;
use Illuminate\Database\Eloquent\Model;

class PricingFormula extends Model
{
    protected $fillable = ['shop_id', 'name', 'expression', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    private ?Formula $parsed = null;

    public function shop()
    {
        return $this->belongsTo(Shop::class);
    }

    /**
     * Rate before GST for these prices, never above MRP without GST.
     * Null when the formula gives nothing a bill could use: a value it needs is
     * missing, it divides by zero, or the result is not above zero.
     */
    public function rateFor(?float $mrp, ?float $cost, float $gstRate): ?float
    {
        // A blank price and a zero price both mean "not known".
        $mrp = $mrp > 0 ? $mrp : null;
        $exGst = $mrp === null ? null : $mrp * 100 / (100 + $gstRate);

        try {
            $this->parsed ??= Formula::parse($this->expression);
            $rate = $this->parsed->evaluate([
                'MRP' => $mrp, 'COST' => $cost > 0 ? $cost : null, 'GST' => $gstRate, 'MRP_EX_GST' => $exGst,
            ]);
        } catch (FormulaException) {
            return null;
        }

        $rate = round($exGst === null ? $rate : min($rate, $exGst), 2);

        // The largest amount a bill line can store.
        return $rate > 0 && $rate < 100000000 ? $rate : null;
    }
}
