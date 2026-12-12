<?php

namespace App\Services;

/**
 * GST maths for one bill. Pure functions: no database access.
 *
 * - Retail shops bill at GST-inclusive prices (like MRP): GST is taken out of the price.
 * - Wholesale shops bill at GST-exclusive rates (like PTR): GST is added on top.
 * - The bill discount % is applied to every line before GST.
 * - The bill total is rounded to the nearest rupee; the difference is "round off".
 */
class BillCalculator
{
    /**
     * @return array{gross: float, discount_amount: float, taxable_amount: float, tax_amount: float, total: float}
     */
    public static function line(float $rate, int $quantity, float $gstRate, float $discountPercent, bool $pricesIncludeTax): array
    {
        $gross = round($rate * $quantity, 2);
        $discount = round($gross * $discountPercent / 100, 2);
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
