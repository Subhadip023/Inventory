<?php

namespace App\Services;

/**
 * GST maths for one bill. Pure functions: no database access.
 *
 * - Retail shops bill at GST-inclusive prices (like MRP): GST is taken out of the price.
 * - Wholesale shops bill at GST-exclusive rates (like PTR): GST is added on top.
 * - The bill discount comes off every line before GST: a % of each, or an amount in
 *   rupees shared over the lines by their value (see shareDiscount()).
 * - The bill total is rounded to the nearest rupee; the difference is "round off".
 */
class BillCalculator
{
    /** The largest part of a bill that can be given as discount, in %. */
    public const MAX_DISCOUNT = 90;

    /**
     * Each line's part of a bill discount in rupees. The parts add up to it exactly.
     *
     * @param  array<int, float>  $gross  value of each line before discount
     * @return array<int, float>
     */
    public static function shareDiscount(array $gross, float $discount): array
    {
        $total = round(array_sum($gross), 2);
        $soFar = $given = 0.0;

        return array_map(function ($g) use ($discount, $total, &$soFar, &$given) {
            $soFar = round($soFar + $g, 2);
            $upToHere = $total > 0 ? round($discount * $soFar / $total, 2) : 0.0;
            $part = round($upToHere - $given, 2);
            $given = $upToHere;

            return $part;
        }, $gross);
    }

    /**
     * @param  ?float  $discountAmount  the line's discount in rupees, in place of the %
     * @return array{gross: float, discount_amount: float, taxable_amount: float, tax_amount: float, total: float}
     */
    public static function line(float $rate, int $quantity, float $gstRate, float $discountPercent, bool $pricesIncludeTax, ?float $discountAmount = null): array
    {
        $gross = round($rate * $quantity, 2);
        $discount = $discountAmount ?? round($gross * $discountPercent / 100, 2);
        $afterDiscount = $gross - $discount;

        if ($pricesIncludeTax) {
            $total = round($afterDiscount, 2);
            $taxable = round($total * 100 / (100 + $gstRate), 2);
            $tax = round($total - $taxable, 2);
        } else {
            $taxable = round($afterDiscount, 2);
            $tax = round($taxable * $gstRate / 100, 2);
            $total = round($taxable + $tax, 2);
        }

        return [
            'gross' => $gross,
            'discount_amount' => $discount,
            'taxable_amount' => $taxable,
            'tax_amount' => $tax,
            'total' => $total,
        ];
    }

    /**
     * @param  array<int, array{gross: float, discount_amount: float, taxable_amount: float, tax_amount: float, total: float}>  $lines
     * @return array{sub_total: float, discount_amount: float, taxable_amount: float, tax_amount: float, round_off: float, net_amount: float}
     */
    public static function totals(array $lines): array
    {
        $sum = fn (string $key) => round(array_sum(array_column($lines, $key)), 2);

        $exact = $sum('total');
        $net = round($exact);

        return [
            'sub_total' => $sum('gross'),
            'discount_amount' => $sum('discount_amount'),
            'taxable_amount' => $sum('taxable_amount'),
            'tax_amount' => $sum('tax_amount'),
            'round_off' => round($net - $exact, 2),
            'net_amount' => (float) $net,
        ];
    }
}
