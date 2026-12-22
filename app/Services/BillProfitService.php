<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Profit on bills: what the goods sold for after discount and without GST,
 * less what they cost. The rupee round-off is left out.
 *
 * Bills made before costs were stored use the batch's current purchase price
 * and are marked "estimated". When a cost is not known at all, or the bill
 * predates per-line amounts, profit is null rather than a guess.
 */
class BillProfitService
{
    /** Whether a line sells for less than it cost. False when the cost is not known. */
    public static function losesMoney(float $taxableAmount, int $quantity, ?float $unitCost): bool
    {
        return $unitCost !== null && $taxableAmount < round($unitCost * $quantity, 2);
    }

    /**
     * Profit for each of a shop's bills, keyed by order id. Cancelled bills are left out.
     *
     * @return Collection<int, array{sales: float, cost: float, profit: ?float, margin: ?float, estimated: bool}>
     */
    public function forShop(int $shopId): Collection
    {
        return DB::table('order_items as i')
            ->join('orders as o', 'o.id', '=', 'i.order_id')
            ->leftJoin('batches as b', 'b.id', '=', 'i.batch_id')
            ->where('o.shop_id', $shopId)
            ->whereNull('o.cancelled_at')
            ->groupBy('i.order_id')
            ->selectRaw('i.order_id,
                SUM(i.taxable_amount) as sales,
                SUM(ROUND(i.quantity * COALESCE(i.cost_price, b.purchase_price, 0), 2)) as cost,
                SUM(CASE WHEN COALESCE(i.cost_price, b.purchase_price) IS NULL OR i.total = 0 THEN 1 ELSE 0 END) as unknown_lines,
                SUM(CASE WHEN i.cost_price IS NULL THEN 1 ELSE 0 END) as estimated_lines')
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->order_id => self::figures(
                (float) $r->sales, (float) $r->cost, $r->unknown_lines == 0, $r->estimated_lines > 0
            )]);
    }

    /**
     * One bill: the total, and each line keyed by order item id.
     *
     * @return array{total: array, items: array<int, array>}
     */
    public function forOrder(Order $order): array
    {
        $order->loadMissing('orderItems.batch');

        $items = $order->orderItems->mapWithKeys(function (OrderItem $item) {
            $cost = $item->cost_price ?? $item->batch?->purchase_price;

            return [$item->id => self::figures(
                (float) $item->taxable_amount,
                round((float) $cost * $item->quantity, 2),
                $cost !== null && (float) $item->total > 0,
                $item->cost_price === null,
            )];
        });

        return [
            'total' => self::figures(
                $items->sum('sales'),
                $items->sum('cost'),
                $items->isNotEmpty() && $items->every(fn ($i) => $i['profit'] !== null),
                $items->contains('estimated', true),
            ),
            'items' => $items->all(),
        ];
    }

    /**
     * Totals for today and this month, by the shop's calendar. Bills whose
     * profit is not known are counted in "left_out", not in the figures.
     *
     * @param  Collection<int, Order>  $orders
     * @param  Collection<int, array>  $profits  from forShop()
     */
    public function periods(Collection $orders, Collection $profits): array
    {
        $now = Carbon::now(config('app.business_timezone', 'Asia/Kolkata'));

        return collect(['today' => $now->copy()->startOfDay(), 'month' => $now->copy()->startOfMonth()])
            ->map(function (Carbon $from) use ($orders, $profits) {
                $rows = $orders->filter(fn (Order $o) => !$o->isCancelled() && $o->created_at?->gte($from))->map(fn (Order $o) => $profits->get($o->id));
                $known = $rows->filter(fn ($r) => $r !== null && $r['profit'] !== null);

                return self::figures($known->sum('sales'), $known->sum('cost'), true, $known->contains('estimated', true))
                    + ['bills' => $rows->count(), 'left_out' => $rows->count() - $known->count()];
            })->all();
    }

    private static function figures(float $sales, float $cost, bool $known, bool $estimated): array
    {
        $profit = $known ? round($sales - $cost, 2) : null;

        return [
            'sales' => round($sales, 2),
            'cost' => round($cost, 2),
            'profit' => $profit,
            'margin' => $profit !== null && $sales > 0 ? round($profit / $sales * 100, 1) : null,
            'estimated' => $known && $estimated,
        ];
    }
}
